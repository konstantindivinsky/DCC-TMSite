<?php
declare(strict_types=1);
require __DIR__.'/../src/Orders/OrderQuote.php';
require __DIR__.'/../src/Orders/SandboxOrderRepository.php';
use Dcc\TmSite\Orders\{CatalogItem,OrderQuote,SandboxOrderRepository,StockUnavailable,OrderAccessDenied};

function check(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
function rejects(callable $f,string $class):void {
    try { $f(); } catch (Throwable $e) { check($e instanceof $class,'Unexpected exception: '.$e::class); return; }
    throw new RuntimeException('Expected rejection: '.$class);
}
$socket=$argv[1]??'';
if (!preg_match('~^/tmp/tm-db\.[A-Za-z0-9]+/db\.sock$~D',$socket) || !file_exists($socket)) {
    throw new RuntimeException('Only disposable test socket permitted.');
}
$db=new PDO('mysql:unix_socket='.$socket.';dbname=tm_ci_sandbox;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$repo=new SandboxOrderRepository($db);
$catalog=[
    'a-test'=>new CatalogItem('a-test','Test A',1000,true),
    'z-test'=>new CatalogItem('z-test','Test Z',2000,true),
    'race-test'=>new CatalogItem('race-test','Race',1000,true),
];
$quote=static fn(array $q)=>OrderQuote::calculate($q,$catalog,0,0);
if (($argv[2]??'')==='race') {
    try { $repo->reserve($quote(['race-test'=>1])); echo "reserved\n"; }
    catch (StockUnavailable) { echo "unavailable\n"; }
    exit;
}
$db->exec("INSERT INTO tm_stock VALUES ('a-test',3,0),('z-test',1,0),('race-test',1,0)");
$count=static fn(string $sql):int=>(int)$db->query($sql)->fetchColumn();
$before=$count('SELECT COUNT(*) FROM tm_orders');
$order=$repo->reserve($quote(['z-test'=>1,'a-test'=>2]));
check(strlen($order->guestToken)===64,'Token length');
check($count("SELECT reserved FROM tm_stock WHERE sku='a-test'")===2,'Stock reserved');
check($count('SELECT COUNT(*) FROM tm_orders')===$before+1,'Order persisted');
$stmt=$db->prepare('SELECT total_minor,HEX(guest_token_hash) AS hash FROM tm_orders WHERE id=?');
$stmt->execute([$order->id]);$stored=$stmt->fetch(PDO::FETCH_ASSOC);
check((int)$stored['total_minor']===4000,'Trusted order total');
check(strtolower($stored['hash'])===hash('sha256',$order->guestToken),'Only token hash stored');
rejects(fn()=>$repo->reserve($quote(['a-test'=>1,'z-test'=>1])),StockUnavailable::class);
check($count("SELECT reserved FROM tm_stock WHERE sku='a-test'")===2,'Partial reservation rolled back');
check($count('SELECT COUNT(*) FROM tm_orders')===$before+1,'Failed order rolled back');
rejects(fn()=>$repo->cancelUnstarted($order->id,str_repeat('a',64)),OrderAccessDenied::class);
$repo->cancelUnstarted($order->id,$order->guestToken);
$repo->cancelUnstarted($order->id,$order->guestToken);
check($count("SELECT SUM(reserved) FROM tm_stock WHERE sku IN ('a-test','z-test')")===0,'Cancellation released stock once');
$pending=$repo->reserve($quote(['a-test'=>1]));
$insert=$db->prepare("INSERT INTO tm_payment_attempts(id,order_id,provider,environment,merchant_id,currency,amount_minor,create_key,capture_key) VALUES ('test-pending',?,'paypal','sandbox','merchant','USD',1000,'test-create','test-capture')");
$insert->execute([$pending->id]);
rejects(fn()=>$repo->cancelUnstarted($pending->id,$pending->guestToken),DomainException::class);
check($count("SELECT reserved FROM tm_stock WHERE sku='a-test'")===1,'Payment intent blocks release');
// Two independent processes compete for the final unit.
$workers=[];
for($i=0;$i<2;$i++){
    $p=proc_open([PHP_BINARY,__FILE__,$socket,'race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    check(is_resource($p),'Race worker start');fclose($pipes[0]);$workers[]=[$p,$pipes];
}
$results=[];
foreach($workers as [$p,$pipes]){
    $results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);check(proc_close($p)===0,'Race worker failed: '.$err);
}
sort($results);
check($results===['reserved','unavailable'],'Exactly one worker reserves final unit');
check($count("SELECT reserved FROM tm_stock WHERE sku='race-test'")===1,'No oversell');
echo "MariaDB order repository checks passed (rollback, ownership, cancellation, two-process contention).\n";

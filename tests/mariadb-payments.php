<?php
declare(strict_types=1);
require __DIR__.'/../src/Orders/OrderQuote.php';
require __DIR__.'/../src/Orders/SandboxOrderRepository.php';
require __DIR__.'/../src/Recovery/DispatchGate.php';
require __DIR__.'/../src/Payments/PaymentAttempt.php';
require __DIR__.'/../src/Payments/SandboxPaymentRepository.php';
use Dcc\TmSite\Orders\{CatalogItem,OrderQuote,SandboxOrderRepository};
use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel,DispatchBlocked};
use Dcc\TmSite\Payments\{SandboxPaymentRepository,CreatedOrderObservation,CaptureObservation,CaptureStatus,PaymentState,PaymentMismatch};
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $f,string $type):void {
    try{$f();}catch(Throwable $e){check($e instanceof $type,'Unexpected exception '.$e::class);return;}
    throw new RuntimeException('Expected rejection '.$type);
}
$socket=$argv[1]??'';
if(!preg_match('~^/tmp/tm-db\.[A-Za-z0-9]+/db\.sock$~D',$socket)||!file_exists($socket))throw new RuntimeException('Disposable socket required.');
$db=new PDO('mysql:unix_socket='.$socket.';dbname=tm_ci_sandbox;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$dir=dirname($socket).'/payment-fence';
check(mkdir($dir,0700),'Private state');
check(touch($dir.'/dispatch.lock')&&chmod($dir.'/dispatch.lock',0600),'Private lock');
$gate=new DispatchGate($dir);
$generation=$gate->enterRecovery();
$repo=new SandboxPaymentRepository($db,$gate);$orders=new SandboxOrderRepository($db);
$db->exec("INSERT INTO tm_stock VALUES ('payment-test',10,0)");
$quote=OrderQuote::calculate(['payment-test'=>1],['payment-test'=>new CatalogItem('payment-test','Test',2500,true)],500,0);
$order=$orders->reserve($quote);
$begin=fn()=>$repo->begin($order->id,$order->guestToken,'paypal','merchant',$generation);
rejects($begin,DispatchBlocked::class);
$gate->activate($generation);$gate->enable(DispatchChannel::Payment,$generation);
rejects(fn()=>$repo->begin($order->id,str_repeat('a',64),'paypal','merchant',$generation),DomainException::class);
$intent=$begin();$repeat=$begin();
check($intent->id===$repeat->id&&$intent->createKey===$repeat->createKey&&$intent->captureKey===$repeat->captureKey,'Stable payment intent');
check($intent->amountMinor===3000&&$intent->status==='creating','Trusted amount');
rejects(fn()=>$repo->begin($order->id,$order->guestToken,'stripe','merchant',$generation),DomainException::class);
$create=fn(string $remote,int $amount=3000)=>new CreatedOrderObservation('paypal','sandbox',$remote,'merchant','USD',$amount);
rejects(fn()=>$repo->bindCreated($order->id,$intent->id,$generation,$create('remote-a',1)),PaymentMismatch::class);
$repo->bindCreated($order->id,$intent->id,$generation,$create('remote-a'));
$repo->bindCreated($order->id,$intent->id,$generation,$create('remote-a'));
rejects(fn()=>$repo->bindCreated($order->id,$intent->id,$generation,$create('remote-b')),PaymentMismatch::class);
$repo->markAmbiguous($order->id,$intent->id,$generation);
check($begin()->status==='reconciliation_required','Ambiguous intent held');
$observe=fn(string $remote,string $capture,int $amount=3000,CaptureStatus $status=CaptureStatus::Completed)=>new CaptureObservation('paypal','sandbox',$remote,'merchant','USD',$amount,$status,$capture);
rejects(fn()=>$repo->reconcile($order->id,$intent->id,$generation,$observe('remote-a','cap-a',1)),PaymentMismatch::class);
check($repo->reconcile($order->id,$intent->id,$generation,$observe('remote-a','cap-a'))===PaymentState::Captured,'Verified capture persisted');
check($repo->reconcile($order->id,$intent->id,$generation,$observe('remote-a','cap-a'))===PaymentState::Captured,'Duplicate capture no-op');
check($repo->reconcile($order->id,$intent->id,$generation,$observe('remote-a','cap-a',3000,CaptureStatus::Pending))===PaymentState::Captured,'Out of order pending cannot downgrade');
rejects(fn()=>$repo->reconcile($order->id,$intent->id,$generation,$observe('remote-a','cap-other')),PaymentMismatch::class);
$repo->markAmbiguous($order->id,$intent->id,$generation);
check($begin()->status==='captured','Ambiguity cannot downgrade capture');
$check=$db->prepare('SELECT status,fulfillment_status FROM tm_orders WHERE id=?');$check->execute([$order->id]);
check($check->fetch(PDO::FETCH_ASSOC)===['status'=>'reconciliation_required','fulfillment_status'=>'blocked'],'No premature fulfillment');
$other=$orders->reserve($quote);
$second=$repo->begin($other->id,$other->guestToken,'paypal','merchant',$generation);
rejects(fn()=>$repo->bindCreated($other->id,$second->id,$generation,$create('remote-a')),PDOException::class);
$repo->bindCreated($other->id,$second->id,$generation,$create('remote-b'));
rejects(fn()=>$repo->reconcile($other->id,$second->id,$generation,$observe('remote-b','cap-a')),PDOException::class);
$expired=$orders->reserve($quote);
$expire=$db->prepare('UPDATE tm_reservations SET expires_at=DATE_SUB(UTC_TIMESTAMP(6),INTERVAL 1 SECOND) WHERE order_id=?');$expire->execute([$expired->id]);
rejects(fn()=>$repo->begin($expired->id,$expired->guestToken,'paypal','merchant',$generation),DomainException::class);
$new=$gate->enterRecovery();$gate->activate($new);$gate->enable(DispatchChannel::Payment,$new);
rejects(fn()=>$repo->markAmbiguous($other->id,$second->id,$generation),DispatchBlocked::class);
rejects(fn()=>$repo->markAmbiguous($other->id,$second->id,$new),DispatchBlocked::class);
rejects(fn()=>$repo->begin($other->id,$other->guestToken,'paypal','merchant',$new),DomainException::class);
$events=$db->prepare('SELECT COUNT(*) FROM tm_business_events WHERE order_id IN (?,?)');$events->execute([$order->id,$other->id]);
check((int)$events->fetchColumn()===0,'No premature notifications');
echo "MariaDB payment repository checks passed (intent identity, capture verification, recovery fence; no network).\n";

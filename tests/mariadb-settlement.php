<?php
declare(strict_types=1);
require __DIR__.'/../src/Orders/OrderQuote.php';
require __DIR__.'/../src/Orders/SandboxOrderRepository.php';
require __DIR__.'/../src/Recovery/DispatchGate.php';
require __DIR__.'/../src/Payments/PaymentAttempt.php';
require __DIR__.'/../src/Payments/SandboxPaymentRepository.php';
require __DIR__.'/../src/Notifications/SandboxNotificationLedger.php';
use Dcc\TmSite\Orders\{CatalogItem,OrderQuote,SandboxOrderRepository};
use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel,DispatchBlocked};
use Dcc\TmSite\Payments\{SandboxPaymentRepository,CreatedOrderObservation,CaptureObservation,CaptureStatus,PaymentMismatch};
use Dcc\TmSite\Notifications\{NotificationRecipient,NotificationType};
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $f,string $type):void {
    try{$f();}catch(Throwable $e){check($e instanceof $type,'Unexpected exception '.$e::class);return;}
    throw new RuntimeException('Expected rejection '.$type);
}
$socket=$argv[1]??'';
if(!preg_match('~^/tmp/tm-db\.[A-Za-z0-9]+/db\.sock$~D',$socket)||!file_exists($socket))throw new RuntimeException('Disposable socket required.');
$db=new PDO('mysql:unix_socket='.$socket.';dbname=tm_ci_sandbox;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$dir=dirname($socket).'/settlement-fence';
check(mkdir($dir,0700),'Private state');
check(touch($dir.'/dispatch.lock')&&chmod($dir.'/dispatch.lock',0600),'Private lock');
$gate=new DispatchGate($dir);$gen=$gate->enterRecovery();$gate->activate($gen);$gate->enable(DispatchChannel::Payment,$gen);
$repo=new SandboxPaymentRepository($db,$gate);$orders=new SandboxOrderRepository($db);
$db->exec("INSERT INTO tm_stock VALUES ('settle-test',20,0)");
$quote=OrderQuote::calculate(['settle-test'=>2],['settle-test'=>new CatalogItem('settle-test','Test',2000,true)],500,0);
$staff=new NotificationRecipient(NotificationType::StaffNewOrder,'staff:owner');
$customer=new NotificationRecipient(NotificationType::CustomerConfirmation,'customer:order');
$prepare=function(string $suffix)use($repo,$orders,$quote,$gen):array{
    $o=$orders->reserve($quote);
    $p=$repo->begin($o->id,$o->guestToken,'paypal','merchant',$gen);
    $repo->bindCreated($o->id,$p->id,$gen,new CreatedOrderObservation('paypal','sandbox','settle-'.$suffix,'merchant','USD',4500));
    return [$o,$p,new CaptureObservation('paypal','sandbox','settle-'.$suffix,'merchant','USD',4500,CaptureStatus::Completed,'settle-cap-'.$suffix)];
};
$read=function(string $sql,array $args=[])use($db){$s=$db->prepare($sql);$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC);};
$counts=function(string $id)use($read):array{
    $r=$read('SELECT (SELECT COUNT(*) FROM tm_fulfillment_outbox WHERE order_id=?) AS queue_count,
        (SELECT COUNT(*) FROM tm_business_events WHERE order_id=?) AS event_count,
        (SELECT COUNT(*) FROM tm_notification_intents n JOIN tm_business_events e ON e.id=n.event_id WHERE e.order_id=?) AS mail_count',[$id,$id,$id]);
    return array_map('intval',$r);
};
[$o,$p,$capture]=$prepare('good');
check($repo->settleFreshSandboxCapture($o->id,$p->id,$gen,$capture,true,[$staff,$customer]),'Fresh eligible capture');
check(!$repo->settleFreshSandboxCapture($o->id,$p->id,$gen,$capture,true,[$staff,$customer]),'Duplicate capture does not settle again');
check($counts($o->id)===['queue_count'=>1,'event_count'=>1,'mail_count'=>2],'One queue event, two intents');
check($read('SELECT status,fulfillment_status FROM tm_orders WHERE id=?',[$o->id])===['status'=>'paid','fulfillment_status'=>'queued'],'Paid and queued');
check(array_map('intval',$read("SELECT on_hand,reserved FROM tm_stock WHERE sku='settle-test'"))===['on_hand'=>18,'reserved'=>0],'Stock consumed once');
check($read('SELECT status FROM tm_reservations WHERE order_id=?',[$o->id])['status']==='consumed','Reservation consumed');
check($read('SELECT generation FROM tm_fulfillment_outbox WHERE order_id=?',[$o->id])['generation']===$gen,'Queue generation bound');
[$o2,$p2,$cap2]=$prepare('expired');
$s=$db->prepare('UPDATE tm_reservations SET expires_at=DATE_SUB(UTC_TIMESTAMP(6),INTERVAL 1 SECOND) WHERE order_id=?');$s->execute([$o2->id]);
check(!$repo->settleFreshSandboxCapture($o2->id,$p2->id,$gen,$cap2,true,[$staff,$customer]),'Expired capture held');
check($read('SELECT status FROM tm_payment_attempts WHERE id=?',[$p2->id])['status']==='captured','Late capture evidence retained');
check($read('SELECT status FROM tm_orders WHERE id=?',[$o2->id])['status']==='reconciliation_required','Expired order held');
check(array_sum($counts($o2->id))===0,'No late capture notifications');
[$o3,$p3,$cap3]=$prepare('ambiguous');
$repo->markAmbiguous($o3->id,$p3->id,$gen);
check(!$repo->settleFreshSandboxCapture($o3->id,$p3->id,$gen,$cap3,true,[$staff,$customer]),'Ambiguous capture held');
check(array_sum($counts($o3->id))===0,'No ambiguous notification');
[$o4,$p4,$cap4]=$prepare('ineligible');
check(!$repo->settleFreshSandboxCapture($o4->id,$p4->id,$gen,$cap4,false,[$staff,$customer]),'External eligibility false holds capture');
check(array_sum($counts($o4->id))===0,'No ineligible notification');
[$o5,$p5,$cap5]=$prepare('rollback');
$balance=$read("SELECT on_hand,reserved FROM tm_stock WHERE sku='settle-test'");
rejects(fn()=>$repo->settleFreshSandboxCapture($o5->id,$p5->id,$gen,$cap5,true,[$staff,$staff]),InvalidArgumentException::class);
check($read("SELECT on_hand,reserved FROM tm_stock WHERE sku='settle-test'")===$balance,'Invalid notification rolls back stock');
check($read('SELECT status FROM tm_payment_attempts WHERE id=?',[$p5->id])['status']==='awaiting_approval','Rollback capture record');
check(array_sum($counts($o5->id))===0,'Rollback queue and events');
$new=$gate->enterRecovery();$gate->activate($new);$gate->enable(DispatchChannel::Payment,$new);
rejects(fn()=>$repo->settleFreshSandboxCapture($o5->id,$p5->id,$new,$cap5,true,[$staff,$customer]),DispatchBlocked::class);
check(array_sum($counts($o5->id))===0,'No old-generation settlement');
echo "MariaDB sandbox settlement checks passed (atomic stock, event, queue, rollback and recovery holds; no external calls).\n";

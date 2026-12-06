<?php
declare(strict_types=1);
require __DIR__.'/../src/Recovery/DispatchGate.php';
require __DIR__.'/../src/Notifications/SandboxNotificationLedger.php';
use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel,DispatchBlocked};
use Dcc\TmSite\Notifications\{SandboxNotificationLedger,BusinessEvent,NotificationType,NotificationRecipient};

function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $f,string $type):void {
    try{$f();}catch(Throwable $e){check($e instanceof $type,'Unexpected exception '.$e::class);return;}
    throw new RuntimeException('Expected rejection '.$type);
}
$socket=$argv[1]??'';
if(!preg_match('~^/tmp/tm-db\.[A-Za-z0-9]+/db\.sock$~D',$socket)||!file_exists($socket))throw new RuntimeException('Disposable socket required.');
$db=new PDO('mysql:unix_socket='.$socket.';dbname=tm_ci_sandbox;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$dir=dirname($socket).'/notification-fence';
check(mkdir($dir,0700),'Private state');
check(touch($dir.'/dispatch.lock')&&chmod($dir.'/dispatch.lock',0600),'Private lock');
$gate=new DispatchGate($dir);
$ledger=new SandboxNotificationLedger($db,$gate);
$old=$gate->enterRecovery();$gate->activate($old);$gate->enable(DispatchChannel::Email,$old);
$insert=$db->prepare("INSERT INTO tm_orders(id,guest_token_hash,currency,subtotal_minor,shipping_minor,tax_minor,total_minor,status)
    VALUES (?,UNHEX(SHA2(?,256)),'USD',1000,0,0,1000,'paid')");
foreach(['mail-old','mail-new','mail-rollback','mail-ambiguous'] as $order)$insert->execute([$order,$order]);
$staff=new NotificationRecipient(NotificationType::StaffNewOrder,'staff:owner');
$customer=new NotificationRecipient(NotificationType::CustomerConfirmation,'customer:order');
$record=function(string $order,string $gen,array $recipients)use($db,$ledger):bool{
    $db->beginTransaction();
    try{$ok=$ledger->record($order,BusinessEvent::OrderPaid,$gen,$recipients);$db->commit();return $ok;}
    catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
};
$id=function(string $order,NotificationType $type)use($db):int{
    $s=$db->prepare('SELECT n.id FROM tm_notification_intents n JOIN tm_business_events e ON e.id=n.event_id WHERE e.order_id=? AND n.notification_type=?');
    $s->execute([$order,$type->value]);return (int)$s->fetchColumn();
};
$status=function(int $id)use($db):string{
    $s=$db->prepare('SELECT status FROM tm_notification_intents WHERE id=?');$s->execute([$id]);return (string)$s->fetchColumn();
};
$sent=0;$fake=static function(array $row)use(&$sent):void{++$sent;};
rejects(fn()=>$ledger->record('mail-old',BusinessEvent::OrderPaid,$old,[$staff]),LogicException::class);
check($record('mail-old',$old,[$staff,$customer]),'Initial event');
check(!$record('mail-old',$old,[$staff]),'Duplicate event no new intents');
$oldSent=$id('mail-old',NotificationType::StaffNewOrder);
$oldPending=$id('mail-old',NotificationType::CustomerConfirmation);
check($ledger->dispatchPending($oldSent,$fake)&&$sent===1,'Initial dispatch');
check(!$ledger->dispatchPending($oldSent,$fake)&&$sent===1,'No repeat delivery');
$db->beginTransaction();
$ledger->record('mail-rollback',BusinessEvent::OrderPaid,$old,[$staff]);$db->rollBack();
check($id('mail-rollback',NotificationType::StaffNewOrder)===0,'Rollback removes intent');
check($record('mail-ambiguous',$old,[$staff]),'Ambiguous event');
$ambiguous=$id('mail-ambiguous',NotificationType::StaffNewOrder);
rejects(fn()=>$ledger->dispatchPending($ambiguous,static function(){throw new RuntimeException('Simulated timeout');}),RuntimeException::class);
check($status($ambiguous)==='ambiguous','Timeout held for review');
check(!$ledger->dispatchPending($ambiguous,$fake),'No blind retry');
$new=$gate->enterRecovery();
rejects(fn()=>$ledger->dispatchPending($oldPending,$fake),DispatchBlocked::class);
check($ledger->quarantineRestored()===2,'Restore quarantines unsent and ambiguous jobs');
check($status($oldSent)==='sent','Sent history preserved');
$gate->activate($new);$gate->enable(DispatchChannel::Email,$new);
check(!$record('mail-old',$new,[$staff,$customer]),'Historical event replay after activation is a no-op');
check(!$ledger->dispatchPending($oldPending,$fake)&&!$ledger->dispatchPending($ambiguous,$fake)&&$sent===1,'No restored mail');
check($record('mail-new',$new,[$staff,$customer]),'Genuinely new order');
check($ledger->dispatchPending($id('mail-new',NotificationType::StaffNewOrder),$fake),'New staff notification');
check($ledger->dispatchPending($id('mail-new',NotificationType::CustomerConfirmation),$fake)&&$sent===3,'New customer notification only');
echo "MariaDB notification ledger checks passed (deduplication, rollback, ambiguity, recovery quarantine; fake transport only).\n";

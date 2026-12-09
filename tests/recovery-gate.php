<?php
declare(strict_types=1);
require __DIR__.'/../src/Recovery/DispatchGate.php';

use Dcc\TmSite\Recovery\{DispatchGate,DispatchChannel,DispatchBlocked};

function check(bool $value,string $message):void {
    if (!$value) throw new RuntimeException($message);
}
function blocked(callable $action):void {
    try {$action();} catch (DispatchBlocked) {return;}
    throw new RuntimeException('Expected recovery gate rejection.');
}
$dir=sys_get_temp_dir().'/tm-recovery-'.bin2hex(random_bytes(12));
check(mkdir($dir,0700),'Create private test state');
try {
    $dir=realpath($dir);
    $calls=0;
    $send=static function () use (&$calls):string {++$calls; return 'fake dispatch';};
    $gate=new DispatchGate($dir);
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,str_repeat('a',64),$send));
    check(touch($dir.'/dispatch.lock') && chmod($dir.'/dispatch.lock',0600),'Provision lock');
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,str_repeat('a',64),$send));
    $old=$gate->enterRecovery();
    foreach (DispatchChannel::cases() as $channel) blocked(fn()=>$gate->dispatch($channel,$old,$send));
    blocked(fn()=>$gate->enable(DispatchChannel::Email,$old));
    $gate->activate($old);
    blocked(fn()=>$gate->activate($old));
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,$old,$send));
    $gate->enable(DispatchChannel::Email,$old);
    check($gate->dispatch(DispatchChannel::Email,$old,$send)==='fake dispatch' && $calls===1,'Explicit channel dispatch');
    blocked(fn()=>$gate->dispatch(DispatchChannel::Payment,$old,$send));
    $new=$gate->enterRecovery();
    check($new!==$old,'Recovery rotates generation');
    $gate=new DispatchGate($dir); // Simulate restart.
    foreach (DispatchChannel::cases() as $channel) blocked(fn()=>$gate->dispatch($channel,$old,$send));
    blocked(fn()=>$gate->activate($old));
    $gate->activate($new);
    $gate->enable(DispatchChannel::Email,$new);
    for($i=0;$i<250;$i++) blocked(fn()=>$gate->dispatch(DispatchChannel::Email,$old,$send));
    check($calls===1,'No historical dispatches after cutover');
    check($gate->dispatch(DispatchChannel::Email,$new,$send)==='fake dispatch' && $calls===2,'New-generation dispatch');
    file_put_contents($dir.'/dispatch.json','{invalid');
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,$new,$send));
    $last=$gate->enterRecovery();
    $gate->activate($last);
    $gate->enable(DispatchChannel::Email,$last);
    chmod($dir.'/dispatch.json',0644);
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,$last,$send));
    check($calls===2,'Invalid or exposed state blocks dispatch');
    unlink($dir.'/dispatch.json');
    blocked(fn()=>$gate->dispatch(DispatchChannel::Email,$last,$send));
    echo "Recovery gate checks passed (fake callbacks only; no external calls).\n";
} finally {
    foreach(glob($dir.'/*')?:[] as $path) unlink($path);
    rmdir($dir);
}

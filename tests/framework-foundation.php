<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function check(bool $condition,string $message):void {
    if (!$condition) throw new RuntimeException($message);
}
$manifest=json_decode(file_get_contents($root.'/composer.json'),true,flags:JSON_THROW_ON_ERROR);
check($manifest['require']['laravel/framework']==='^13.0','Laravel major constraint');
check($manifest['require']['php']==='^8.3','PHP minimum');
check($manifest['autoload']['classmap']===['src/'],'Existing domain services included');
$missing=[];
foreach($manifest['require'] as $name=>$constraint) {
    if(str_starts_with($name,'ext-')&&!extension_loaded(substr($name,4))) $missing[]=$name;
}
check(PHP_VERSION_ID>=80300&&PHP_VERSION_ID<90000,'Unsupported PHP runtime');
$composer=trim((string)shell_exec('command -v composer 2>/dev/null'));
echo 'Framework preflight: PHP '.PHP_VERSION.'; missing extensions: '.($missing?implode(', ',$missing):'none').'; Composer: '.($composer!==''?'available':'not detected').".\n";
echo "Runtime compatibility is unverified until a reviewed lockfile is installed and tested.\n";
// The opt-in flag must not be required in normal preview deployments.
$env=getenv('TM_FRAMEWORK_PREVIEW');
putenv('TM_FRAMEWORK_PREVIEW=0');
$entry=escapeshellarg($root.'/framework/public/index.php');
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.$entry);
check($out==='Framework preview unavailable.','Framework disabled by default');
$artisan=escapeshellarg($root.'/framework/artisan');
exec(escapeshellarg(PHP_BINARY).' '.$artisan.' 2>&1',$lines,$status);
check($status!==0&&str_contains(implode("\n",$lines),'Framework preview disabled'),'CLI disabled by default');
if($env===false)putenv('TM_FRAMEWORK_PREVIEW');else putenv('TM_FRAMEWORK_PREVIEW='.$env);
echo "Framework foundation static/preflight checks passed (dependencies and actual boot not tested).\n";

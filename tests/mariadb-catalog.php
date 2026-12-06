<?php
declare(strict_types=1);
require __DIR__.'/../src/Orders/OrderQuote.php';
require __DIR__.'/../src/Orders/SandboxOrderRepository.php';
require __DIR__.'/../src/Catalog/SandboxCatalogRepository.php';
use Dcc\TmSite\Catalog\{SandboxCatalogRepository,ProductDetails,ProductStatus,CatalogConflict};
use Dcc\TmSite\Orders\{OrderQuote,SandboxOrderRepository};
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $f,string $type):void {
    try{$f();}catch(Throwable $e){check($e instanceof $type,'Unexpected exception '.$e::class);return;}
    throw new RuntimeException('Expected rejection '.$type);
}
$socket=$argv[1]??'';
if(!preg_match('~^/tmp/tm-db\.[A-Za-z0-9]+/db\.sock$~D',$socket)||!file_exists($socket))throw new RuntimeException('Disposable socket required.');
$db=new PDO('mysql:unix_socket='.$socket.';dbname=tm_ci_sandbox;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$repo=new SandboxCatalogRepository($db);$orders=new SandboxOrderRepository($db);
$actor='test:admin';
$d=fn(string $slug,int $price=3499,string $desc='Test fragrance')=>new ProductDetails($slug,'Test fragrance',$desc,'Wood, amber',100,$price,'fragrance',0,true);
$read=function(string $sql,array $args=[])use($db){$s=$db->prepare($sql);$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC);};
$sku='catalog-test';
$repo->create($sku,$d('catalog-test'),$actor);
check($repo->activeProducts()===[],'Draft hidden');
rejects(fn()=>$repo->create('catalog-other',$d('catalog-test'),$actor),PDOException::class);
check($read("SELECT sku FROM tm_stock WHERE sku='catalog-other'")===false,'Duplicate slug rolls back stock');
$repo->setStock($sku,1,5,$actor);
$repo->transition($sku,2,ProductStatus::Active,$actor);
check(count($repo->activeProducts())===1,'Published product visible');
check($repo->quoteCatalog()[$sku]->unitMinor===3499,'Trusted catalog price');
rejects(fn()=>$repo->edit($sku,1,$d('catalog-test',100),$actor),CatalogConflict::class);
$quote=OrderQuote::calculate([$sku=>2],$repo->quoteCatalog(),0,0);
$order=$orders->reserve($quote); // Existing synthetic reservation seam; integration gate still open.
rejects(fn()=>$repo->setStock($sku,3,1,$actor),CatalogConflict::class);
$repo->edit($sku,3,$d('catalog-test',3999),$actor);
check($repo->quoteCatalog()[$sku]->unitMinor===3999,'Price update visible');
check((int)$read('SELECT unit_minor FROM tm_order_lines WHERE order_id=?',[$order->id])['unit_minor']===3499,'Historical price unchanged');
$repo->transition($sku,4,ProductStatus::Hidden,$actor);
check($repo->quoteCatalog()===[],'Hidden excluded from quote source');
rejects(fn()=>OrderQuote::calculate([$sku=>1],$repo->quoteCatalog(),0,0),DomainException::class);
$repo->transition($sku,5,ProductStatus::Archived,$actor);
rejects(fn()=>$repo->transition($sku,6,ProductStatus::Active,$actor),CatalogConflict::class);
$repo->duplicate($sku,'catalog-copy','catalog-copy',$actor);
check($read("SELECT status,featured FROM tm_products WHERE sku='catalog-copy'")===['status'=>'draft','featured'=>0],'Duplicate is unfeatured draft');
check(array_map('intval',$read("SELECT on_hand,reserved FROM tm_stock WHERE sku='catalog-copy'"))===['on_hand'=>0,'reserved'=>0],'Duplicate stock zero');
$repo->transition($sku,6,ProductStatus::Draft,$actor);
check($repo->activeProducts()===[],'Restored product requires republishing');
$repo->transition($sku,7,ProductStatus::Active,$actor);
check((int)$read("SELECT reserved FROM tm_stock WHERE sku='catalog-test'")['reserved']===2,'Existing reservation unchanged');
$repo->create('catalog-incomplete',$d('catalog-incomplete',100,''),$actor);
rejects(fn()=>$repo->transition('catalog-incomplete',1,ProductStatus::Active,$actor),CatalogConflict::class);
check((int)$read("SELECT COUNT(*) AS n FROM tm_catalog_audit WHERE sku='catalog-test'")['n']===8,'Audit records for successful mutations only');
echo "MariaDB catalog repository checks passed (drafts, lifecycle, price snapshots, stock protection, audit; no public routes).\n";

<?php
declare(strict_types=1);
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Lax','path'=>'/']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$products=[
 'blackout'=>['name'=>'Blackout','notes'=>'Woody · Amber · Spice','description'=>'A proposed warm scent built around woods, amber and aromatic spice.','cents'=>3499,'size'=>'100 mL','image'=>'bottle.svg'],
 'overdrive'=>['name'=>'Overdrive','notes'=>'Citrus · Aromatic · Musk','description'=>'A proposed bright citrus scent with aromatic notes and a soft musk base.','cents'=>3499,'size'=>'100 mL','image'=>'bottle.svg'],
 'afterburn'=>['name'=>'Afterburn','notes'=>'Leather · Smoke · Vanilla','description'=>'A proposed rich scent with leather, smoky notes and vanilla.','cents'=>3499,'size'=>'100 mL','image'=>'bottle.svg'],
 'discovery-kit'=>['name'=>'Discovery kit','notes'=>'Three fragrance samples','description'=>'Try all three proposed fragrances before choosing a full-size bottle. Sample sizes and packaging are not finalized.','cents'=>999,'size'=>'3 samples','image'=>'kit.svg']
];
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function money(int $c):string{return '$'.number_format($c/100,2);}
function url(string $page,array $args=[]):string{return '?'.http_build_query(['page'=>$page]+$args);}
function go(string $page):never{header('Location: '.url($page),true,303);exit;}
function field(array $source,string $name):string{return is_string($source[$name]??null)?$source[$name]:'';}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$_SESSION['cart']??=[];
$cart=&$_SESSION['cart'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],field($_POST,'csrf'))){http_response_code(403);exit('Invalid form token. Reload the page and try again.');}
 $id=field($_POST,'id');$action=field($_POST,'action');
 if(!isset($products[$id])||!in_array($action,['add','update','remove'],true)){http_response_code(400);exit('Invalid product or action.');}
 if($action==='add'){$cart[$id]=min(10,($cart[$id]??0)+1);}
 elseif($action==='remove'){unset($cart[$id]);}
 else{$q=filter_var(field($_POST,'quantity'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10]]);if($q===false){http_response_code(400);exit('Quantity must be between 1 and 10.');}$cart[$id]=$q;}
 $_SESSION['message']='Bag updated.';go('cart');
}
$page=field($_GET,'page')?:'home';$id=field($_GET,'id');$p=$products[$id]??null;
$allowed=['home','fragrances','product','discovery-kit','cart','checkout','confirmation','about','contact','shipping','privacy','terms','account','search'];
if(!in_array($page,$allowed,true)||($page==='product'&&!$p)){http_response_code(404);$page='not-found';}
if($page==='discovery-kit'){$id='discovery-kit';$p=$products[$id];}
$count=array_sum($cart);$subtotal=0;foreach($cart as $sku=>$qty){if(isset($products[$sku]))$subtotal+=$products[$sku]['cents']*$qty;}
$message=$_SESSION['message']??'';unset($_SESSION['message']);
function imageTag(array $p,string $class=''):void{echo '<img class="'.e($class).'" src="assets/'.e($p['image']).'" alt="'.e($p['name'].' packaging illustration').'" width="'.($p['image']==='kit.svg'?'460':'220').'" height="'.($p['image']==='kit.svg'?'270':'460').'">';}
function addForm(string $id,string $label='Add to bag'):void{echo '<form method="post" action="'.e(url('cart')).'"><input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'"><input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="action" value="add"><button class="button" type="submit">'.e($label).'</button></form>';}
function productGrid(array $products):void{echo '<div class="collection">';foreach($products as $id=>$p){if($id==='discovery-kit')continue;echo '<article class="product"><a href="'.e(url('product',['id'=>$id])).'">';imageTag($p);echo '</a><h2><a href="'.e(url('product',['id'=>$id])).'">'.e($p['name']).'</a></h2><p>'.e($p['notes']).'</p><p class="price">'.money($p['cents']).'</p>';addForm($id);echo '</article>';}echo '</div>';}
function kitBand():void{echo '<section class="kit-band dark"><div class="wrap"><img src="assets/kit.svg" alt="Illustration of proposed three-sample discovery kit" width="460" height="270"><div><h2 class="title">Discovery kit</h2><p>Try three fragrance samples and find your favorite.</p><p class="price">$9.99</p><a class="button" href="'.e(url('discovery-kit')).'">View the kit</a></div></div></section>';}
$title=($page==='product'&&$p)?$p['name']:ucwords(str_replace('-',' ',$page));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=e($title)?> | Toxic Masculinity</title><link rel="stylesheet" href="assets/style.css"></head><body>
<a class="skip" href="#main">Skip to content</a>
<header class="header dark"><div class="wrap"><a class="brand" href="<?=e(url('home'))?>"><span class="mark" aria-hidden="true">TM</span> TOXIC MASCULINITY</a><nav class="nav" aria-label="Main navigation"><?php foreach(['fragrances'=>'Fragrances','discovery-kit'=>'Discovery kit','about'=>'About','search'=>'Search','cart'=>'Bag ('.$count.')'] as $nav=>$label):?><a href="<?=e(url($nav))?>" <?=$page===$nav?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></nav></div></header>
<div class="preview">Development preview · illustrative products and prices · no live orders</div>
<main id="main">
<?php if($page==='home'||$page==='fragrances'):?>
<section class="hero dark"><div class="wrap"><div><h1><?=$page==='home'?'MEN’S <span class="accent">FRAGRANCES</span>':'THE <span class="accent">COLLECTION</span>'?></h1><?php if($page==='home'):?><a class="button" href="<?=e(url('fragrances'))?>">Shop fragrances →</a><?php else:?><p>Explore the proposed collection.</p><?php endif;?></div><img src="assets/bottle.svg" alt="Cylindrical aluminum fragrance bottle illustration" width="220" height="460"></div></section>
<section class="section wrap" aria-label="Fragrances"><?php productGrid($products);?></section><?php kitBand();?>
<?php elseif($page==='product'||$page==='discovery-kit'):?>
<section class="section wrap"><a href="<?=e(url('fragrances'))?>">← All fragrances</a><div class="detail"><div class="photo <?=$id==='discovery-kit'?'kit':''?>"><?php imageTag($p);?></div><div><h1 class="title"><?=e(strtoupper($p['name']))?></h1><p><?=e($p['notes'])?></p><p class="price"><?=money($p['cents'])?></p><p><?=e($p['description'])?></p><p>Size: <?=e($p['size'])?></p><?php addForm($id);?><p><a href="<?=e(url('shipping'))?>">Shipping and returns</a></p><details class="rule" open><summary>Scent details</summary><p><?=e($p['notes'])?>. Final scent information and performance require validation.</p></details><details class="rule"><summary>Product information</summary><p>Packaging, ingredients and usage instructions are pending approval.</p></details></div></div></section><?php if($id!=='discovery-kit')kitBand();?>
<?php elseif($page==='cart'||$page==='checkout'):?>
<section class="section wrap"><h1 class="title"><?=$page==='cart'?'YOUR BAG':'CHECKOUT PREVIEW'?></h1><?php if($message):?><p class="notice" role="status"><?=e($message)?></p><?php endif;?>
<?php if(!$cart):?><p>Your bag is empty.</p><a class="button" href="<?=e(url('fragrances'))?>">Shop fragrances</a><?php else:?><div class="cart-layout"><div><?php if($page==='checkout'):?><h2>Guest checkout</h2><p class="notice">Preview only. Shipping, payment, taxes and order submission are not enabled. No personal or card information is collected.</p><p>Planned checkout: delivery details → eligible ground shipping → payment → review.</p><a href="<?=e(url('cart'))?>">Edit bag</a><?php endif;?>
<?php foreach($cart as $sku=>$qty):$item=$products[$sku];?><article class="cart-row"><?php imageTag($item);?><div><h2><?=e($item['name'])?></h2><p><?=e($item['size'])?> · <?=money($item['cents'])?> each</p><p><?=money($item['cents']*$qty)?> (quantity <?=$qty?>)</p><?php if($page==='cart'):?><form class="qty" method="post" action="<?=e(url('cart'))?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="id" value="<?=e($sku)?>"><label for="qty-<?=e($sku)?>">Quantity</label><input id="qty-<?=e($sku)?>" name="quantity" type="number" min="1" max="10" value="<?=$qty?>" required><button class="button secondary" name="action" value="update">Update</button><button class="button secondary" name="action" value="remove" formnovalidate>Remove</button></form><?php endif;?></div></article><?php endforeach;?><p><a href="<?=e(url('fragrances'))?>">Continue shopping</a></p></div><aside class="summary dark"><h2>Order summary</h2><dl><div><dt>Subtotal</dt><dd><?=money($subtotal)?></dd></div><div><dt>Shipping</dt><dd>Not calculated</dd></div><div><dt>Tax</dt><dd>Not calculated</dd></div></dl><?php if($page==='cart'):?><a class="button" href="<?=e(url('checkout'))?>">Preview checkout</a><?php else:?><p>Ordering is disabled in this preview.</p><?php endif;?><p><a href="<?=e(url('shipping'))?>">Shipping information</a></p></aside></div><?php endif;?></section>
<?php elseif($page==='search'):?>
<section class="section wrap"><h1 class="title">SEARCH</h1><form class="search" method="get"><input type="hidden" name="page" value="search"><label for="q">Name or scent</label><input id="q" name="q" type="search" maxlength="80" value="<?=e(field($_GET,'q'))?>"><button class="button">Search</button></form><?php $q=trim(field($_GET,'q'));$results=array_filter($products,fn($a)=>$q!==''&&stripos($a['name'].' '.$a['notes'],$q)!==false);if($q!==''):?><p><?=count($results)?> results</p><ul><?php foreach($results as $key=>$result):?><li><a href="<?=e(url('product',['id'=>$key]))?>"><?=e($result['name'])?> — <?=money($result['cents'])?></a></li><?php endforeach;?></ul><?php endif;?></section>
<?php else:?>
<section class="section wrap narrow"><h1 class="title"><?=e(strtoupper($title))?></h1>
<?php switch($page){case 'about':?><p>Toxic Masculinity is a proposed independent men's fragrance brand with industrial aluminum packaging.</p><p>Explore the collection or try the proposed discovery kit.</p><a class="button" href="<?=e(url('fragrances'))?>">Shop fragrances</a><?php break;case 'contact':?><p>Customer support is not connected in this preview. Contact details and service policies must be approved before launch.</p><p><a href="<?=e(url('shipping'))?>">Shipping and returns</a></p><?php break;case 'shipping':?><p>Alcohol-based fragrances require eligible shipping methods. Delivery rates, destinations and return terms will be confirmed before sales are enabled.</p><?php break;case 'privacy':case 'terms':?><p>Production policy is pending approval. This preview uses a session cookie for the bag and does not accept orders or collect customer details.</p><?php break;case 'account':?><p>Customer accounts are planned. Guest checkout will remain available when ordering is enabled.</p><?php break;case 'confirmation':?><p>Order confirmation preview. No order has been placed and no payment has been collected.</p><a class="button" href="<?=e(url('home'))?>">Return home</a><?php break;default:?><p>This page could not be found.</p><a href="<?=e(url('home'))?>">Return home</a><?php }?></section>
<?php endif;?></main><footer class="footer dark"><div class="wrap"><a class="brand" href="<?=e(url('home'))?>">TM · TOXIC MASCULINITY</a><nav aria-label="Support"><?php foreach(['shipping'=>'Shipping & returns','contact'=>'Contact','account'=>'Account','privacy'=>'Privacy','terms'=>'Terms'] as $nav=>$label):?><a href="<?=e(url($nav))?>"><?=e($label)?></a><?php endforeach;?></nav></div></footer></body></html>

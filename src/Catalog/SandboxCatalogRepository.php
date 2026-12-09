<?php
declare(strict_types=1);

namespace Dcc\TmSite\Catalog;

use PDO;
use Dcc\TmSite\Orders\CatalogItem;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Hidden = 'hidden';
    case Archived = 'archived';
}

final class CatalogConflict extends \DomainException {}

final readonly class ProductDetails
{
    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        public string $scentNotes,
        public int $sizeMl,
        public int $priceMinor,
        public string $collection,
        public int $sortOrder=0,
        public bool $featured=false,
    ) {
        foreach ([$slug,$collection] as $key) {
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$key) || strlen($key)>120) {
                throw new \InvalidArgumentException('Invalid product or collection slug.');
            }
        }
        if (trim($name)==='' || strlen($name)>200 || strlen($description)>16000
            || strlen($scentNotes)>500 || $sizeMl<1 || $sizeMl>5000
            || $priceMinor<1 || $priceMinor>1000000 || $sortOrder<0 || $sortOrder>1000000) {
            throw new \InvalidArgumentException('Invalid product details.');
        }
    }
}

/**
 * Sandbox-only persistence. Actor identity MUST come from an authenticated,
 * authorized admin service, not a browser parameter. That service and MFA,
 * CSRF, media uploads and public storefront integration remain unimplemented.
 * No external calls. Use product then stock locks consistently for future
 * catalog-aware order creation. Existing orders retain line snapshots.
 */
final class SandboxCatalogRepository
{
    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') {
            throw new \InvalidArgumentException('MariaDB connection required.');
        }
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    }

    public function create(string $sku,ProductDetails $details,string $actor):void
    {
        $this->validateIdentity($sku,$actor);
        $this->transaction(fn()=>$this->insertDraft($sku,$details,$actor,'created'));
    }

    public function duplicate(string $sourceSku,string $newSku,string $newSlug,string $actor):void
    {
        $this->validateIdentity($sourceSku,$actor);
        $this->validateIdentity($newSku,$actor);
        $this->transaction(function()use($sourceSku,$newSku,$newSlug,$actor):void {
            $row=$this->lock($sourceSku);
            $details=new ProductDetails($newSlug,$row['name'],$row['description'],$row['scent_notes'],
                (int)$row['size_ml'],(int)$row['price_minor'],$row['collection_slug'],(int)$row['sort_order'],false);
            $this->insertDraft($newSku,$details,$actor,'duplicated');
        });
    }

    public function edit(string $sku,int $version,ProductDetails $details,string $actor):void
    {
        $this->validateIdentity($sku,$actor);
        $this->transaction(function()use($sku,$version,$details,$actor):void {
            $row=$this->lock($sku,$version);
            if ($row['status']==='archived') throw new CatalogConflict('Restore archived product before editing.');
            if ($row['status']==='active') $this->requirePublishable($details->description,$details->scentNotes);
            $sql='UPDATE tm_products SET slug=?,name=?,description=?,scent_notes=?,size_ml=?,price_minor=?,
                collection_slug=?,sort_order=?,featured=?,version=version+1 WHERE sku=?';
            $this->db->prepare($sql)->execute([...$this->values($details),$sku]);
            $this->audit($sku,$actor,'edited',$version,$version+1,$row['status'],$row['status']);
        });
    }

    public function transition(string $sku,int $version,ProductStatus $target,string $actor):void
    {
        $this->validateIdentity($sku,$actor);
        $this->transaction(function()use($sku,$version,$target,$actor):void {
            $row=$this->lock($sku,$version);
            $action=match($row['status'].':'.$target->value) {
                'draft:active','hidden:active'=>'published',
                'active:hidden'=>'hidden',
                'draft:archived','active:archived','hidden:archived'=>'archived',
                'archived:draft'=>'restored',
                default=>throw new CatalogConflict('Invalid product status transition.'),
            };
            if ($target===ProductStatus::Active) $this->requirePublishable($row['description'],$row['scent_notes']);
            $this->db->prepare('UPDATE tm_products SET status=?,version=version+1 WHERE sku=?')
                ->execute([$target->value,$sku]);
            $this->audit($sku,$actor,$action,$version,$version+1,$row['status'],$target->value);
        });
    }

    /** Change on-hand stock only. Reserved quantity is never directly editable. */
    public function setStock(string $sku,int $version,int $onHand,string $actor):void
    {
        $this->validateIdentity($sku,$actor);
        if ($onHand<0 || $onHand>1000000) throw new \InvalidArgumentException('Invalid stock quantity.');
        $this->transaction(function()use($sku,$version,$onHand,$actor):void {
            $row=$this->lock($sku,$version);
            if ($row['status']==='archived') throw new CatalogConflict('Restore archived product before adjusting stock.');
            $stmt=$this->db->prepare('SELECT on_hand,reserved FROM tm_stock WHERE sku=? FOR UPDATE');
            $stmt->execute([$sku]);$stock=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$stock || $onHand<(int)$stock['reserved']) throw new CatalogConflict('Stock is already reserved.');
            $this->db->prepare('UPDATE tm_stock SET on_hand=? WHERE sku=?')->execute([$onHand,$sku]);
            $this->db->prepare('UPDATE tm_products SET version=version+1 WHERE sku=?')->execute([$sku]);
            $this->audit($sku,$actor,'stock_adjusted',$version,$version+1,$row['status'],$row['status'],(int)$stock['on_hand'],$onHand);
        });
    }

    /** Active products only. Stock availability is informational until reservation. */
    public function activeProducts():array
    {
        return $this->db->query("SELECT p.sku,p.slug,p.name,p.description,p.scent_notes,p.size_ml,p.price_minor,
            p.collection_slug,p.sort_order,p.featured,p.version,s.on_hand-s.reserved AS available_stock
            FROM tm_products p JOIN tm_stock s ON s.sku=p.sku
            WHERE p.status='active' ORDER BY p.sort_order,p.sku")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Trusted catalog snapshot; checkout must revalidate through reserveCatalogQuote. */
    public function quoteCatalog():array
    {
        $items=[];
        foreach($this->activeProducts() as $row) {
            $items[$row['sku']]=new CatalogItem($row['sku'],$row['name'],(int)$row['price_minor'],(int)$row['available_stock']>0,(int)$row['version']);
        }
        return $items;
    }

    private function insertDraft(string $sku,ProductDetails $details,string $actor,string $action):void
    {
        // Existing legacy stock/line identities must never be repurposed.
        $old=$this->db->prepare('SELECT sku FROM tm_order_lines WHERE sku=? LIMIT 1 FOR UPDATE');
        $old->execute([$sku]);
        if ($old->fetchColumn()!==false) throw new CatalogConflict('SKU already has historical orders.');
        $this->db->prepare('INSERT INTO tm_stock(sku,on_hand,reserved) VALUES (?,0,0)')->execute([$sku]);
        $this->db->prepare('INSERT INTO tm_products(sku,slug,name,description,scent_notes,size_ml,price_minor,
            collection_slug,sort_order,featured) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$sku,...$this->values($details)]);
        $this->audit($sku,$actor,$action,null,1,null,'draft');
    }

    private function values(ProductDetails $d):array
    {
        return [$d->slug,$d->name,$d->description,$d->scentNotes,$d->sizeMl,$d->priceMinor,$d->collection,$d->sortOrder,(int)$d->featured];
    }

    private function requirePublishable(string $description,string $notes):void
    {
        if (trim($description)==='' || trim($notes)==='') throw new CatalogConflict('Complete product details before publishing.');
    }

    private function validateIdentity(string $sku,string $actor):void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$sku)
            || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9:_-]{0,99}$/D',$actor)) {
            throw new \InvalidArgumentException('Invalid catalog identity.');
        }
    }

    private function lock(string $sku,?int $version=null):array
    {
        $stmt=$this->db->prepare('SELECT * FROM tm_products WHERE sku=? FOR UPDATE');
        $stmt->execute([$sku]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($version!==null && (int)$row['version']!==$version)) {
            throw new CatalogConflict('Product missing or changed; reload before editing.');
        }
        return $row;
    }

    private function audit(string $sku,string $actor,string $action,?int $oldVersion,int $newVersion,
        ?string $oldStatus,string $newStatus,?int $oldStock=null,?int $newStock=null):void
    {
        $this->db->prepare('INSERT INTO tm_catalog_audit
            (sku,actor_key,action,old_version,new_version,old_status,new_status,old_on_hand,new_on_hand)
            VALUES (?,?,?,?,?,?,?,?,?)')->execute([$sku,$actor,$action,$oldVersion,$newVersion,$oldStatus,$newStatus,$oldStock,$newStock]);
    }

    private function transaction(callable $action):void
    {
        if ($this->db->inTransaction()) throw new \LogicException('Catalog repository owns its transaction.');
        $this->db->beginTransaction();
        try {
            $action();$this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}

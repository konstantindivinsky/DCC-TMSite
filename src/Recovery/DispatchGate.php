<?php
declare(strict_types=1);

namespace Dcc\TmSite\Recovery;

enum DispatchChannel: string
{
    case Checkout = 'checkout';
    case Payment = 'payment';
    case Webhook = 'webhook';
    case Email = 'email';
    case Fulfillment = 'fulfillment';
}

final class DispatchBlocked extends \RuntimeException {}

/**
 * Local installation fence, independent of imported database settings.
 *
 * Bootstrap must supply a trusted canonical private directory outside the
 * document root and backup/restore payload. The installer must create a
 * private, stable dispatch.lock file before use. Never replace that lock.
 * No HTTP route or automatic activation is provided by this module.
 *
 * Every actual external action must run inside dispatch(), including retries.
 * The persisted event ledger must supply its original authorized generation;
 * never stamp restored work with the current generation.
 *
 * This lock fences cooperating processes on ONE host only. Source host
 * shutdown/fencing, provider reconciliation and owner approval are separate
 * mandatory cutover gates before invoking privileged activation operations.
 */
final class DispatchGate
{
    private readonly string $directory;

    public function __construct(string $directory)
    {
        $resolved = realpath($directory);
        if ($resolved === false || $resolved !== $directory || !is_dir($resolved)
            || (fileperms($resolved) & 0077) !== 0) {
            throw new DispatchBlocked('Private installation state directory unavailable.');
        }
        $this->directory = $resolved;
    }

    /**
     * Privileged installer/recovery service only: rotate generation and close
     * every channel before touching imported data. Waits for in-flight local
     * dispatch callbacks to finish. Interrupted/failed writes do not authorize
     * restore; caller must abort unless this method succeeds.
     */
    public function enterRecovery(): string
    {
        return $this->locked(LOCK_EX, function (): string {
            $generation = bin2hex(random_bytes(32));
            $this->write(['version'=>1,'generation'=>$generation,'mode'=>'recovery','channels'=>[]]);
            return $generation;
        });
    }

    /**
     * Privileged cutover service only. Caller must verify all recovery gates,
     * source fencing and explicit owner authorization before invoking.
     * Activation deliberately leaves every external channel closed.
     */
    public function activate(string $expectedGeneration): void
    {
        $this->locked(LOCK_EX, function () use ($expectedGeneration): void {
            $state = $this->read();
            if ($state['mode'] !== 'recovery' || !hash_equals($state['generation'],$expectedGeneration)) {
                throw new DispatchBlocked('Stale or invalid recovery activation.');
            }
            $state['mode'] = 'active';
            $this->write($state);
        });
    }

    /**
     * Privileged, separately approved channel enablement. No bulk enable.
     */
    public function enable(DispatchChannel $channel, string $expectedGeneration): void
    {
        $this->locked(LOCK_EX, function () use ($channel,$expectedGeneration): void {
            $state = $this->read();
            if ($state['mode'] !== 'active' || !hash_equals($state['generation'],$expectedGeneration)) {
                throw new DispatchBlocked('Channel activation blocked.');
            }
            if (!in_array($channel->value,$state['channels'],true)) {
                $state['channels'][] = $channel->value;
                $this->write($state);
            }
        });
    }

    /**
     * Run a bounded external operation while holding the shared fence.
     * Never call maintenance operations recursively from a dispatch callback.
     * A generation match is necessary, not sufficient: the caller is also
     * responsible for authorization, persisted event provenance and idempotency.
     */
    public function dispatch(DispatchChannel $channel, string $eventGeneration, callable $operation): mixed
    {
        return $this->locked(LOCK_SH, function () use ($channel,$eventGeneration,$operation): mixed {
            $state = $this->read();
            if ($state['mode'] !== 'active' || !hash_equals($state['generation'],$eventGeneration)
                || !in_array($channel->value,$state['channels'],true)) {
                throw new DispatchBlocked('External action blocked by installation recovery gate.');
            }
            return $operation();
        });
    }

    private function locked(int $mode, callable $operation): mixed
    {
        $path = $this->directory.'/dispatch.lock';
        clearstatcache(true,$path);
        if (is_link($path) || !is_file($path) || (fileperms($path) & 0077) !== 0) {
            throw new DispatchBlocked('Private dispatch lock unavailable.');
        }
        $lock = @fopen($path,'r+b');
        if ($lock === false) {
            throw new DispatchBlocked('Dispatch lock cannot be opened.');
        }
        try {
            if (!flock($lock,$mode)) {
                throw new DispatchBlocked('Dispatch lock cannot be acquired.');
            }
            return $operation();
        } finally {
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }

    private function read(): array
    {
        $path = $this->directory.'/dispatch.json';
        clearstatcache(true,$path);
        if (is_link($path) || !is_file($path) || (fileperms($path) & 0077) !== 0) {
            throw new DispatchBlocked('Installation state unavailable.');
        }
        $raw = @file_get_contents($path,false,null,0,4097);
        if ($raw === false || strlen($raw)>4096) {
            throw new DispatchBlocked('Installation state unreadable.');
        }
        try {
            $state = json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new DispatchBlocked('Installation state invalid.');
        }
        if (!is_array($state) || count($state)!==4 || ($state['version']??null)!==1
            || !is_string($state['generation']??null) || !preg_match('/^[a-f0-9]{64}$/D',$state['generation'])
            || !in_array($state['mode']??null,['recovery','active'],true)
            || !is_array($state['channels']??null) || !array_is_list($state['channels'])) {
            throw new DispatchBlocked('Installation state invalid.');
        }
        $valid = array_column(DispatchChannel::cases(),'value');
        foreach ($state['channels'] as $channel) {
            if (!is_string($channel) || !in_array($channel,$valid,true)) {
                throw new DispatchBlocked('Installation channel invalid.');
            }
        }
        if (count(array_unique($state['channels']))!==count($state['channels'])
            || ($state['mode']==='recovery' && $state['channels']!==[])) {
            throw new DispatchBlocked('Installation state inconsistent.');
        }
        return $state;
    }

    private function write(array $state): void
    {
        $tmp = $this->directory.'/.dispatch-'.bin2hex(random_bytes(16));
        $handle = @fopen($tmp,'xb');
        if ($handle===false) {
            throw new DispatchBlocked('Cannot create recovery state.');
        }
        try {
            if (!chmod($tmp,0600)) {
                throw new DispatchBlocked('Cannot protect recovery state.');
            }
            $json = json_encode($state,JSON_THROW_ON_ERROR)."\n";
            if (fwrite($handle,$json)!==strlen($json) || !fflush($handle) || !fsync($handle)) {
                throw new DispatchBlocked('Cannot persist recovery state.');
            }
            if (!rename($tmp,$this->directory.'/dispatch.json')) {
                throw new DispatchBlocked('Cannot replace recovery state.');
            }
        } finally {
            fclose($handle);
            if (is_file($tmp)) unlink($tmp);
        }
    }
}

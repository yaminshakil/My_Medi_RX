<?php

namespace App\Services\Security;

use Illuminate\Contracts\Session\Session;
use Illuminate\Session\NullSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Remembers a device challenge for the phone app, which has no session: the app
 * sends the challenge number back with its answer.
 */
class PasskeyChallengeStore
{
    private const SECONDS = 180;

    public function start(): Session
    {
        return new Store('passkey-challenge', new NullSessionHandler);
    }

    public function keep(Session $session): string
    {
        $id = Str::random(40);
        Cache::put($this->key($id), $session->all(), self::SECONDS);

        return $id;
    }

    /** A challenge answers one request, whether or not that succeeds. */
    public function take(string $id): Session
    {
        $session = $this->start();
        $session->put(Cache::pull($this->key($id), []));

        return $session;
    }

    private function key(string $id): string
    {
        return 'app-passkey:'.hash('sha256', $id);
    }
}

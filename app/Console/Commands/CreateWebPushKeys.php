<?php

namespace App\Console\Commands;

use App\Services\WebPush\WebPushCrypto;
use App\Services\WebPush\WebPushService;
use Illuminate\Console\Command;

class CreateWebPushKeys extends Command
{
    protected $signature = 'webpush:keys';

    protected $description = 'Create the keys this site needs to send phone and browser alerts';

    /**
     * Existing keys are never replaced: every phone would stop receiving alerts.
     */
    public function handle(WebPushService $push): int
    {
        $path = app()->environmentFilePath();
        $environment = is_file($path) ? (string) file_get_contents($path) : '';

        if ($push->isConfigured() || preg_match('/^WEB_PUSH_(PUBLIC|PRIVATE)_KEY=\S+/m', $environment)) {
            $this->info('The keys already exist. Nothing was changed.');

            return self::SUCCESS;
        }

        $keys = WebPushCrypto::createKeys();
        $environment = rtrim((string) preg_replace('/^WEB_PUSH_(PUBLIC|PRIVATE)_KEY=.*\R?/m', '', $environment));

        if (file_put_contents($path, $environment."\n\nWEB_PUSH_PUBLIC_KEY={$keys['public']}\nWEB_PUSH_PRIVATE_KEY={$keys['private']}\n", LOCK_EX) === false) {
            $this->error('The settings file could not be written.');

            return self::FAILURE;
        }

        $this->info('Keys created. Phone and browser alerts can now be switched on.');

        return self::SUCCESS;
    }
}

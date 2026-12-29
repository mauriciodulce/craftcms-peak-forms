<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Env;
use MauricioDulce\PeakForms\Enums\IpMode;

class Settings extends PluginSettings
{
    public string $ipMode = IpMode::Full->value;

    /** Zero keeps every submission. */
    public int $retentionDays = 0;

    public string $turnstileSiteKey = '$TURNSTILE_SITE_KEY';

    public string $turnstileSecretKey = '$TURNSTILE_SECRET_KEY';

    /** An unknown value is treated as the most private one. */
    public function ipMode(): IpMode
    {
        return IpMode::tryFrom($this->ipMode) ?? IpMode::Anonymized;
    }

    public function turnstileSiteKey(): ?string
    {
        return Env::parse($this->turnstileSiteKey);
    }

    public function turnstileSecretKey(): ?string
    {
        return Env::parse($this->turnstileSecretKey);
    }

    public function hasTurnstileKeys(): bool
    {
        return filled($this->turnstileSiteKey()) && filled($this->turnstileSecretKey());
    }
}

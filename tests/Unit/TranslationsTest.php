<?php

namespace Datalogix\GuardianPasskeys\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['Log in with a passkey'];
    }

    protected static function knownViewLines(): array
    {
        return ['Log in with a passkey'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Logged in with a passkey'];
    }
}

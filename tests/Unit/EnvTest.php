<?php
declare(strict_types=1);

namespace FoodHub\Tests\Unit;

use FoodHub\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    private string $tempFile = '';

    protected function setUp(): void
    {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'foodhub_env_') ?: '';
    }

    protected function tearDown(): void
    {
        if ($this->tempFile !== '' && is_file($this->tempFile)) {
            @unlink($this->tempFile);
        }
        unset($_ENV['FOODHUB_TEST_KEY'], $_SERVER['FOODHUB_TEST_KEY']);
        unset($_ENV['FOODHUB_QUOTED_KEY'], $_SERVER['FOODHUB_QUOTED_KEY']);
        unset($_ENV['FOODHUB_PRESET_KEY'], $_SERVER['FOODHUB_PRESET_KEY']);
    }

    public function testLoadsValuesAndRespectsExistingEnvironmentVariables(): void
    {
        $_ENV['FOODHUB_PRESET_KEY'] = 'from_env';

        file_put_contents(
            $this->tempFile,
            "# Comment line\nFOODHUB_TEST_KEY=alpha\nFOODHUB_QUOTED_KEY=\"hello world\"\nFOODHUB_PRESET_KEY=from_file\n"
        );

        Env::load($this->tempFile);

        $this->assertSame('alpha', Env::get('FOODHUB_TEST_KEY'));
        $this->assertSame('hello world', Env::get('FOODHUB_QUOTED_KEY'));
        $this->assertSame('from_env', Env::get('FOODHUB_PRESET_KEY'));
    }

    public function testMissingFileDoesNotThrow(): void
    {
        Env::load($this->tempFile . '_nonexistent');
        $this->assertSame('fallback', Env::get('FOODHUB_MISSING_KEY', 'fallback'));
    }
}

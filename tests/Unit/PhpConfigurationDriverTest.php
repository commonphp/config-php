<?php

declare(strict_types=1);

namespace CommonPHP\Drivers\Config\PHP\Tests\Unit;

use CommonPHP\Config\Exceptions\ConfigReadException;
use CommonPHP\Config\Exceptions\ConfigValidationException;
use CommonPHP\Config\Exceptions\ConfigWriteException;
use CommonPHP\Drivers\Config\PHP\PhpConfigurationDriver;
use PHPUnit\Framework\TestCase;

final class PhpConfigurationDriverTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'comphp_config_php_'
            . bin2hex(random_bytes(8));

        mkdir($this->temporaryDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->temporaryDirectory);

        parent::tearDown();
    }

    public function testValidateAcceptsValidPhpArrayAndRejectsInvalidPhp(): void
    {
        $driver = $this->driver();

        self::assertTrue($driver->validate((string) file_get_contents($this->fixturePath('valid.php'))));
        self::assertFalse($driver->validate('<?php return ['));
    }

    public function testEncodeCreatesPhpThatCanBeDecoded(): void
    {
        $config = [
            'name' => 'demo',
            'enabled' => true,
            'retries' => 3,
            'database' => [
                'host' => 'localhost',
            ],
        ];

        $driver = $this->driver();

        self::assertSame($config, $driver->decode($driver->encode($config)));
    }

    public function testDecodeReturnsArrayForValidPhpConfig(): void
    {
        self::assertSame(
            [
                'name' => 'demo',
                'enabled' => true,
                'retries' => 3,
                'database' => [
                    'host' => 'localhost',
                ],
            ],
            $this->driver()->decode((string) file_get_contents($this->fixturePath('valid.php')))
        );
    }

    public function testDecodeThrowsWhenPhpReturnsScalar(): void
    {
        $this->expectException(ConfigValidationException::class);

        $this->driver()->decode('<?php return "hello";');
    }

    public function testDecodeThrowsForInvalidPhpSource(): void
    {
        $this->expectException(ConfigValidationException::class);

        $this->driver()->decode('<?php return [');
    }

    public function testReadIncludesTrustedPhpConfigFileReturningArray(): void
    {
        self::assertSame(
            [
                'name' => 'demo',
                'enabled' => true,
                'retries' => 3,
                'database' => [
                    'host' => 'localhost',
                ],
            ],
            $this->driver()->read($this->fixturePath('valid.php'))
        );
    }

    public function testReadThrowsWhenPhpFileReturnsScalar(): void
    {
        $this->expectException(ConfigValidationException::class);

        $this->driver()->read($this->fixturePath('scalar.php'));
    }

    public function testReadThrowsWhenFileDoesNotExist(): void
    {
        $this->expectException(ConfigReadException::class);

        $this->driver()->read($this->tempPath('missing.php'));
    }

    public function testReadThrowsWhenPathIsNotAFile(): void
    {
        $directory = $this->tempPath('directory');
        mkdir($directory);

        $this->expectException(ConfigReadException::class);

        $this->driver()->read($directory);
    }

    public function testReadThrowsWhenFileIsNotReadable(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('File readability permissions are not enforced consistently on Windows.');
        }

        $path = $this->tempPath('unreadable.php');
        file_put_contents($path, '<?php return ["name" => "demo"];');
        chmod($path, 0000);

        try {
            if (is_readable($path)) {
                self::markTestSkipped('The current runtime can still read the chmod-protected file.');
            }

            $this->expectException(ConfigReadException::class);

            $this->driver()->read($path);
        } finally {
            chmod($path, 0600);
        }
    }

    public function testWriteCreatesReadableConfigFile(): void
    {
        $path = $this->tempPath('config.php');
        $config = [
            'name' => 'demo',
            'enabled' => true,
            'database' => [
                'host' => 'localhost',
            ],
        ];

        $driver = $this->driver();
        $driver->write($path, $config);

        self::assertFileExists($path);
        self::assertSame($config, $driver->read($path));
    }

    public function testWriteThrowsWhenParentDirectoryDoesNotExist(): void
    {
        $this->expectException(ConfigWriteException::class);

        $this->driver()->write($this->tempPath('missing/config.php'), ['name' => 'demo']);
    }

    public function testWriteThrowsWhenTargetFileIsNotWritable(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('File writability permissions are not enforced consistently on Windows.');
        }

        $path = $this->tempPath('readonly.php');
        file_put_contents($path, '<?php return ["name" => "old"];');
        chmod($path, 0444);

        try {
            if (is_writable($path)) {
                self::markTestSkipped('The current runtime can still write to the chmod-protected file.');
            }

            $this->expectException(ConfigWriteException::class);

            $this->driver()->write($path, ['name' => 'demo']);
        } finally {
            chmod($path, 0600);
        }
    }

    private function driver(): PhpConfigurationDriver
    {
        return new PhpConfigurationDriver();
    }

    private function fixturePath(string $name): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Fixtures' . DIRECTORY_SEPARATOR . $name;
    }

    private function tempPath(string $name): string
    {
        return $this->temporaryDirectory . DIRECTORY_SEPARATOR . $name;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @chmod($path, 0600);
                @unlink($path);
            }
        }

        @chmod($directory, 0700);
        @rmdir($directory);
    }
}

<?php

declare(strict_types=1);

namespace CommonPHP\Drivers\Config\PHP;

use CommonPHP\Config\Contracts\AbstractConfigDriver;
use CommonPHP\Config\Exceptions\ConfigException;
use CommonPHP\Config\Exceptions\ConfigReadException;
use CommonPHP\Config\Exceptions\ConfigValidationException;
use Throwable;

final class PhpConfigurationDriver extends AbstractConfigDriver
{
    public function validate(string $data): bool
    {
        try {
            $this->decode($data);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function encode(array $config): string
    {
        return "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . "return "
            . var_export($config, true)
            . ";\n";
    }

    public function decode(string $data): array
    {
        $filename = tempnam(sys_get_temp_dir(), 'comphp_config_php_');

        if ($filename === false) {
            throw new ConfigException('Could not create temporary file for PHP configuration decoding.');
        }

        try {
            $result = file_put_contents($filename, $data, LOCK_EX);

            if ($result === false) {
                throw new ConfigException('Could not write temporary PHP configuration file.');
            }

            $config = $this->includeFile($filename);

            if (!is_array($config)) {
                throw new ConfigValidationException('PHP configuration data must return an array.');
            }

            return $config;
        } catch (ConfigException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ConfigValidationException('Invalid PHP configuration data.', $e->getCode(), $e);
        } finally {
            if (is_file($filename)) {
                unlink($filename);
            }
        }
    }

    public function read(string $filename): array
    {
        if (!file_exists($filename)) {
            throw new ConfigReadException('Configuration file does not exist: ' . $filename);
        }

        if (!is_file($filename)) {
            throw new ConfigReadException('Configuration file is not a file: ' . $filename);
        }

        if (!is_readable($filename)) {
            throw new ConfigReadException('Configuration file is not readable: ' . $filename);
        }

        try {
            $config = $this->includeFile($filename);
        } catch (Throwable $e) {
            throw new ConfigReadException('Unexpected error reading PHP configuration file: ' . $filename, $e->getCode(), $e);
        }

        if (!is_array($config)) {
            throw new ConfigValidationException('PHP configuration file must return an array: ' . $filename);
        }

        return $config;
    }

    private function includeFile(string $filename): mixed
    {
        return (static function (string $filename): mixed {
            return include $filename;
        })($filename);
    }
}
<?php

namespace App\Services;

use RuntimeException;

class EnvWriterService
{
    /**
     * Atomically updates or appends key-value pairs in the Laravel .env file.
     *
     * @param array<string, string|int|bool|null> $values
     */
    public function update(array $values): void
    {
        $envPath = base_path('.env');
        if (! file_exists($envPath)) {
            $example = base_path('.env.example');
            if (! file_exists($example)) {
                throw new RuntimeException('.env and .env.example files are missing.');
            }
            copy($example, $envPath);
        }

        if (! is_writable($envPath)) {
            throw new RuntimeException('.env file is not writable by PHP.');
        }

        $content = file_get_contents($envPath);

        foreach ($values as $key => $rawValue) {
            $formatted = $this->formatEnvValue($rawValue);
            $pattern = "/^{$key}=.*$/m";
            $replacement = "{$key}={$formatted}";

            if (preg_match($pattern, $content)) {
                $content = preg_replace($pattern, $replacement, $content, 1);
            } else {
                $content .= PHP_EOL . $replacement;
            }
        }

        file_put_contents($envPath, $content, LOCK_EX);
    }

    private function formatEnvValue(string|int|bool|null $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/\s|[#"\'=]/', $str)) {
            return '"' . str_replace('"', '\\"', $str) . '"';
        }

        return $str;
    }
}

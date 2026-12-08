<?php declare(strict_types=1);

/*
 * Static compatibility check for the plugin's Storefront templates.
 *
 * Verifies that the core storefront templates and blocks the plugin extends
 * (declared in tests/storefront-compat.json) still exist in the installed
 * Shopware storefront. A renamed or removed block does not raise any error in
 * Twig, the notice would just silently disappear, so it is checked here.
 *
 * Usage (inside the Shopware container, from the plugin directory):
 *   php bin/check-storefront-compat.php [--views=<path>] [--config=<path>]
 *
 * Exit code: 0 = all checks passed (warnings allowed), 1 = at least one check failed.
 */

const DEPRECATION_LOOKAHEAD = 6;

$pluginDir = dirname(__DIR__);
$options = getopt('', ['views:', 'config:']);

$views = $options['views']
    ?? $pluginDir . '/../../../vendor/shopware/storefront/Resources/views';
$configFile = $options['config'] ?? $pluginDir . '/tests/storefront-compat.json';

if (!is_dir($views)) {
    fwrite(STDERR, "Storefront views not found: {$views}\n");
    exit(1);
}
$views = (string) realpath($views);

$config = json_decode((string) file_get_contents($configFile), true, 512, JSON_THROW_ON_ERROR);

$failures = 0;
$warnings = 0;

foreach ($config['checks'] as $check) {
    $errors = [];
    $notes = [];

    $files = glob($views . '/' . $check['path']) ?: [];
    $files = array_values(array_filter($files, 'is_file'));

    if ($files === []) {
        $errors[] = sprintf('file not found: %s', $check['path']);
    } else {
        $content = implode("\n", array_map('file_get_contents', $files));

        foreach ($check['contains'] ?? [] as $needle) {
            if (!str_contains($content, $needle)) {
                $errors[] = sprintf('missing "%s" in %s', $needle, $check['path']);
            }
        }

        foreach ($check['regex'] ?? [] as $pattern) {
            if (preg_match($pattern, $content) !== 1) {
                $errors[] = sprintf('no match for %s in %s', $pattern, $check['path']);
            }
        }

        // warnOnDeprecated: symbols the plugin uses. A deprecation is reported only when
        // one of them appears within the lines following an "@deprecated" annotation.
        $symbols = $check['warnOnDeprecated'] ?? [];
        if ($symbols !== []) {
            foreach ($files as $file) {
                $lines = file($file) ?: [];
                foreach ($lines as $no => $line) {
                    if (!str_contains($line, '@deprecated')) {
                        continue;
                    }

                    $following = implode('', array_slice($lines, $no + 1, DEPRECATION_LOOKAHEAD));
                    foreach ($symbols as $symbol) {
                        if (str_contains($following, $symbol)) {
                            $notes[] = sprintf('%s:%d %s', substr($file, strlen($views) + 1), $no + 1, trim($line));
                            break;
                        }
                    }
                }
            }
        }
    }

    if ($errors !== []) {
        ++$failures;
        echo "[FAIL] {$check['name']}\n";
        foreach ($errors as $error) {
            echo "       - {$error}\n";
        }
        echo "       used by: {$check['usedBy']}\n";
        continue;
    }

    if ($notes !== []) {
        ++$warnings;
        echo "[WARN] {$check['name']} (deprecated)\n";
        foreach ($notes as $note) {
            echo "       - {$note}\n";
        }
        echo "       used by: {$check['usedBy']}\n";
        continue;
    }

    echo "[ OK ] {$check['name']}\n";
}

printf("\n%d checks, %d failed, %d with deprecation warnings\n", count($config['checks']), $failures, $warnings);

exit($failures > 0 ? 1 : 0);

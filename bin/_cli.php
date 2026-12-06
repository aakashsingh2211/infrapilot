<?php

declare(strict_types=1);

// Shared CLI bootstrap.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
require dirname(__DIR__) . '/src/bootstrap.php';

/** Parse --key=value / --flag arguments. */
function cli_args(array $argv): array
{
    $out = ['_' => []];
    foreach (array_slice($argv, 1) as $a) {
        if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/', $a, $m)) {
            $out[$m[1]] = $m[2] ?? true;
        } else {
            $out['_'][] = $a;
        }
    }
    return $out;
}

function cli_require_installed(): void
{
    if (!InfraPilot\Core\Config::isInstalled()) {
        fwrite(STDERR, "InfraPilot is not installed yet. Run the web installer or bin/install.php first.\n");
        exit(1);
    }
}

function cli_prompt_hidden(string $label): string
{
    fwrite(STDOUT, $label);
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && stream_isatty(STDIN)) {
        shell_exec('stty -echo');
        $v = trim((string) fgets(STDIN));
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
        return $v;
    }
    return trim((string) fgets(STDIN));
}

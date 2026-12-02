<?php

/**
 * Removes an optional module from this project.
 *
 *     php scripts/remove-feature.php Observability
 *     php scripts/remove-feature.php mobile
 *
 * Optional features ship enabled in this repo so they are developed, reviewed
 * and tested like everything else; the installer strips the ones you did not
 * ask for. Each optional module owns an `uninstall.php` next to its
 * `module.json` that undoes its own wiring into shared files — so adding a new
 * optional feature later means writing that file, with nothing central to edit.
 * `mobile` is the one option that is not a module: it lives in mobile/ and
 * carries its own uninstall.php there.
 *
 * Two phases: uninstall.php only queues edits and deletions (every needle is
 * checked against the file as it will be, in memory), and nothing touches the
 * disk until all of them held. A needle that moved leaves the project exactly
 * as it was, so the script can simply be run again after fixing it.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
chdir($root);

function fail(string $message): never
{
    fwrite(STDERR, "\n  ERRO: {$message}\n\n");
    exit(1);
}

function step(string $message): void
{
    echo "  → {$message}\n";
}

/** @var array<string, string> file => contents once every queued edit is applied */
$pendingEdits = [];

/** @var list<string> */
$pendingRemovals = [];

function replaceOrFail(string $file, string $search, string $replace = ''): void
{
    global $pendingEdits;

    if (! isset($pendingEdits[$file]) && ! is_file($file)) {
        fail("esperava editar {$file}, mas o arquivo não existe");
    }

    $contents = $pendingEdits[$file] ?? file_get_contents($file);

    if (! str_contains($contents, $search)) {
        fail("não achei em {$file} o trecho esperado:\n---\n{$search}\n---\nNada foi alterado.");
    }

    $pendingEdits[$file] = str_replace($search, $replace, $contents);
}

/** Queues a deletion; uninstall.php uses this name, and it runs after the edits are written. */
function rmrf(string $path): void
{
    global $pendingRemovals;

    $pendingRemovals[] = $path;
}

function removeNow(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }

    if (! is_dir($path)) {
        return;
    }

    foreach (array_diff(scandir($path), ['.', '..']) as $entry) {
        removeNow($path.'/'.$entry);
    }

    rmdir($path);
}

$name = $argv[1] ?? fail('uso: php scripts/remove-feature.php <Modulo|mobile>');

$isMobile = $name === 'mobile';
$target = $isMobile ? 'mobile' : "Modules/{$name}";

if (! is_dir($target)) {
    fail("não existe {$target} — já foi removido?");
}

$uninstall = "{$target}/uninstall.php";

if (! is_file($uninstall)) {
    fail("{$target} não tem uninstall.php, então não é uma opção removível");
}

echo "\nRemovendo {$name}\n\n";

require $uninstall;

foreach ($pendingEdits as $file => $contents) {
    file_put_contents($file, $contents);
}

foreach ($pendingRemovals as $path) {
    removeNow($path);
}

step('apagando '.$target);
removeNow($target);

if (! $isMobile && is_file('modules_statuses.json')) {
    $statuses = json_decode(file_get_contents('modules_statuses.json'), true, flags: JSON_THROW_ON_ERROR);
    unset($statuses[$name]);
    file_put_contents(
        'modules_statuses.json',
        json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
    );
}

echo $isMobile
    ? "\nPronto. Rode composer remove laravel/sanctum.\n\n"
    : "\nPronto. Rode composer dump-autoload.\n\n";

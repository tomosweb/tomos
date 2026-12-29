<?php

declare(strict_types=1);

use Tomos\MembersAttachmentMigration;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'Tomos\\') === 0) {
        require_once dirname(__DIR__) . '/core/' . substr($class, 6) . '.php';
    }
});

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $options = getopt('', ['config:', 'document-root:', 'id:', 'article:', 'apply', 'restore', 'offline', 'prepare-narrowing']);
        if (!isset($options['offline']) || !is_string($options['config'] ?? null)
            || !is_string($options['document-root'] ?? null) || !is_string($options['id'] ?? null)
            || (isset($options['apply']) && isset($options['restore']))) {
            throw new RuntimeException('Supply --offline --config=FILE --document-root=DIR --id=32_HEX and either --article=FILE (repeatable), --apply, or --restore.');
        }
        $config = require $options['config'];
        $migration = new MembersAttachmentMigration($config, $options['document-root']);
        if (isset($options['restore'])) {
            $migration->restore($options['id']);
        } elseif (isset($options['apply'])) {
            $migration->apply($options['id']);
        } else {
            $migration->plan($options['id'], (array) ($options['article'] ?? []), isset($options['prepare-narrowing']));
        }
        fwrite(STDOUT, "Members attachment operation completed.\n");
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . "\n");
        exit(1);
    }
}

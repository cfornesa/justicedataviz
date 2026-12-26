<?php
declare(strict_types=1);

require_once __DIR__ . '/../pipeline.php';

if (!defined('JDV_ADMIN_TABLE_PREFIX')) {
    define('JDV_ADMIN_TABLE_PREFIX', '');
}

function jdv_admin_table(string $name): string
{
    $names = ['admin_revisions', 'admin_publishes', 'admin_drafts', 'admin_actions', 'admin_jobs'];
    $prefix = JDV_ADMIN_TABLE_PREFIX;
    if (!in_array($name, $names, true) || !is_string($prefix) ||
        !preg_match('/^[a-zA-Z0-9_]*$/D', $prefix) || strlen($prefix . $name) > 64) {
        throw new InvalidArgumentException('Invalid admin table.');
    }
    return '`' . $prefix . $name . '`';
}

function jdv_admin_body_sha(array $fields): string
{
    $bytes = '';
    foreach (['title', 'description', 'html', 'css', 'js', 'source_name', 'source_url',
              'credit_line', 'embed_theme_default'] as $key) {
        if (!isset($fields[$key]) || !is_string($fields[$key])) {
            throw new InvalidArgumentException('Missing or invalid body field.');
        }
        $bytes .= strlen($fields[$key]) . ':' . $fields[$key];
    }
    return hash('sha256', $bytes);
}

function jdv_admin_schema(): array
{
    $sql = file_get_contents(__DIR__ . '/../../sql/admin.sql');
    if ($sql === false) throw new RuntimeException('Admin schema unavailable.');
    foreach (['admin_revisions', 'admin_publishes', 'admin_drafts', 'admin_actions', 'admin_jobs'] as $name) {
        $sql = str_replace("`$name`", jdv_admin_table($name), $sql);
    }
    return array_values(array_filter(array_map('trim', explode(';', $sql)), 'strlen'));
}

function jdv_admin_migrate(PDO $db, bool $dryRun = false): array
{
    $results = [];
    foreach (jdv_admin_schema() as $sql) {
        if (!preg_match('/^CREATE TABLE IF NOT EXISTS `([a-zA-Z0-9_]+)`/', $sql, $match)) {
            throw new RuntimeException('Invalid admin schema.');
        }
        if ($dryRun) {
            $results[] = $match[1] . ': would ensure';
        } else {
            $query = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
            $query->execute([$match[1]]);
            $exists = (bool) $query->fetchColumn();
            $db->exec($sql);
            $results[] = $match[1] . ($exists ? ': exists' : ': created');
        }
    }
    return $results;
}

/** Only fixed, non-sensitive detail messages are accepted for the audit log. */
function jdv_admin_action(PDO $db, string $actor, string $action, string $result,
    ?string $slug = null, ?string $target = null, ?string $detail = null): void
{
    if (!in_array($actor, ['owner', 'system'], true) ||
        !in_array($action, ['login', 'logout', 'lockout', 'import', 'publish', 'revert', 'draft', 'refresh'], true) ||
        !in_array($result, ['ok', 'noop', 'fail'], true) ||
        ($slug !== null && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) ||
        ($target !== null && !preg_match('/^(?:[0-9]{1,20}|[0-9]{4}-W[0-9]{2})$/D', $target)) ||
        ($detail !== null && !in_array($detail, ['Already done', 'Operation failed', 'Draft saved', 'Draft discarded',
            'No draft change', 'No draft to discard', 'Draft save failed', 'Draft discard failed'], true)) ||
        ($slug !== null && strlen($slug) > 100)) {
        throw new InvalidArgumentException('Invalid audit entry.');
    }
    $detail = $detail === null ? null : jdv_safe_error($detail);
    $table = jdv_admin_table('admin_actions');
    $query = $db->prepare("INSERT INTO $table (`at`, actor, action, slug, target, result, detail) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?)");
    $query->execute([$actor, $action, $slug, $target, $result, $detail]);
}

/** Call after determining whether the requested work was already done. */
function jdv_admin_action_result(PDO $db, bool $alreadyDone, string $actor, string $action,
    ?string $slug = null, ?string $target = null): void
{
    jdv_admin_action($db, $actor, $action, $alreadyDone ? 'noop' : 'ok', $slug, $target,
        $alreadyDone ? 'Already done' : null);
}

function jdv_admin_actions_page(PDO $db, int $page): array
{
    $table = jdv_admin_table('admin_actions');
    $offset = (max(1, min($page, 1000000)) - 1) * 50;
    $query = $db->query("SELECT id, `at`, actor, action, slug, target, result, detail FROM $table ORDER BY id DESC LIMIT 50 OFFSET $offset");
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

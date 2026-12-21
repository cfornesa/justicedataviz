<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';

function jdv_admin_body_fields(): array
{
    return ['title', 'description', 'html', 'css', 'js', 'source_name', 'source_url',
        'credit_line', 'embed_theme_default'];
}

/** Return attribute names and ID values without interpreting markup in scripts or comments. */
function jdv_admin_markers(string $html): array
{
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $markers = [];
    foreach ($doc->getElementsByTagName('*') as $element) {
        foreach ($element->attributes as $attr) {
            if ($attr->name === 'id') $markers[] = 'id=' . $attr->value;
            elseif (str_starts_with($attr->name, 'data-')) $markers[] = $attr->name;
        }
    }
    $markers = array_values(array_unique($markers));
    sort($markers, SORT_STRING);
    return $markers;
}

function jdv_admin_validate_markers(string $html, string $publishedHtml): void
{
    $present = jdv_admin_markers($html);
    foreach (jdv_admin_markers($publishedHtml) as $marker) {
        if (!in_array($marker, $present, true)) throw new InvalidArgumentException('Missing marker: ' . $marker);
    }
}

function jdv_admin_validate_body(array $body, string $publishedHtml): void
{
    foreach (jdv_admin_body_fields() as $field) {
        if (!isset($body[$field]) || !is_string($body[$field]) || !preg_match('//u', $body[$field])) {
            throw new InvalidArgumentException($field . ': valid UTF-8 required');
        }
    }
    foreach (['title', 'description', 'source_name', 'credit_line', 'html', 'css', 'js'] as $field) {
        if (trim($body[$field]) === '') throw new InvalidArgumentException($field . ': required');
    }
    foreach (['title' => 255, 'source_name' => 255, 'credit_line' => 500, 'source_url' => 500] as $field => $limit) {
        if (preg_match_all('/./us', $body[$field]) > $limit) throw new InvalidArgumentException($field . ': too long');
    }
    if (strlen($body['description']) > 65535) throw new InvalidArgumentException('description: too long');
    $url = $body['source_url'];
    if (!filter_var($url, FILTER_VALIDATE_URL) ||
        !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        throw new InvalidArgumentException('source_url: http or https required');
    }
    if (!in_array($body['embed_theme_default'], ['dark', 'light'], true)) {
        throw new InvalidArgumentException('embed_theme_default: dark or light required');
    }
    foreach (['html', 'css', 'js'] as $field) {
        if (strlen($body[$field]) > 512 * 1024) throw new InvalidArgumentException($field . ': exceeds 512 KB');
    }
    jdv_admin_validate_markers($body['html'], $publishedHtml);
}

function jdv_admin_lock_exhibit(PDO $db, string $slug): array
{
    $q = $db->prepare('SELECT * FROM exhibits WHERE slug = ? FOR UPDATE');
    $q->execute([$slug]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Exhibit not found.');
    return $row;
}

function jdv_admin_published(PDO $db, string $slug): ?array
{
    $p = jdv_admin_table('admin_publishes');
    $q = $db->prepare("SELECT * FROM $p WHERE slug = ? ORDER BY id DESC LIMIT 1");
    $q->execute([$slug]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function jdv_admin_revision(PDO $db, string $slug, int $id): array
{
    $r = jdv_admin_table('admin_revisions');
    $q = $db->prepare("SELECT * FROM $r WHERE slug = ? AND id = ?");
    $q->execute([$slug, $id]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Revision not found for exhibit.');
    return $row;
}

/** Caller holds the exhibit lock and owns the transaction. */
function jdv_admin_append_revision(PDO $db, string $slug, array $body, string $origin, ?int $parent): int
{
    if (!$db->inTransaction() || !in_array($origin, ['seed', 'repo', 'admin'], true)) {
        throw new LogicException('Revision requires a transaction and valid origin.');
    }
    $r = jdv_admin_table('admin_revisions');
    $q = $db->prepare("SELECT MAX(rev_no) FROM $r WHERE slug = ? FOR UPDATE");
    $q->execute([$slug]);
    $number = (int) $q->fetchColumn() + 1;
    $fields = jdv_admin_body_fields();
    $cols = implode(', ', $fields);
    $marks = implode(', ', array_fill(0, count($fields), '?'));
    $q = $db->prepare("INSERT INTO $r (slug, rev_no, parent_id, origin, $cols, body_sha256, created_at)
        VALUES (?, ?, ?, ?, $marks, ?, UTC_TIMESTAMP())");
    $q->execute(array_merge([$slug, $number, $parent, $origin],
        array_map(static fn($f) => $body[$f], $fields), [jdv_admin_body_sha($body)]));
    return (int) $db->lastInsertId();
}

function jdv_admin_publish_record(PDO $db, string $slug, int $id, string $action): void
{
    $p = jdv_admin_table('admin_publishes');
    $q = $db->prepare("INSERT INTO $p (slug, rev_id, action, published_at) VALUES (?, ?, ?, UTC_TIMESTAMP())");
    $q->execute([$slug, $id, $action]);
}

function jdv_admin_import_current(PDO $db): int
{
    $slugs = $db->query('SELECT slug FROM exhibits ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN);
    $count = 0;
    foreach ($slugs as $slug) {
        $db->beginTransaction();
        try {
            $row = jdv_admin_lock_exhibit($db, $slug);
            $r = jdv_admin_table('admin_revisions');
            $q = $db->prepare("SELECT id FROM $r WHERE slug = ? LIMIT 1");
            $q->execute([$slug]);
            if ($q->fetchColumn() === false) {
                $sha = jdv_admin_body_sha($row);
                $id = jdv_admin_append_revision($db, $slug, $row, 'seed', null);
                $rev = jdv_admin_revision($db, $slug, $id);
                if ($sha !== $rev['body_sha256'] || $sha !== jdv_admin_body_sha($rev)) {
                    throw new RuntimeException('Import hash mismatch.');
                }
                jdv_admin_publish_record($db, $slug, $id, 'import');
                if ($sha !== jdv_admin_body_sha(jdv_admin_lock_exhibit($db, $slug))) {
                    throw new RuntimeException('Import row changed.');
                }
                $count++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
    return $count;
}

function jdv_admin_save_draft(PDO $db, string $slug, array $body, ?int $parent = null): int
{
    $db->beginTransaction();
    try {
        $row = jdv_admin_lock_exhibit($db, $slug);
        $published = jdv_admin_published($db, $slug);
        if (!$published) throw new RuntimeException('Import exhibit first.');
        $base = jdv_admin_revision($db, $slug, (int) $published['rev_id']);
        $parent ??= (int) $published['rev_id'];
        jdv_admin_revision($db, $slug, $parent);
        jdv_admin_validate_body($body, $base['html']);
        $id = jdv_admin_append_revision($db, $slug, $body, 'admin', $parent);
        $d = jdv_admin_table('admin_drafts');
        $q = $db->prepare("INSERT INTO $d (slug, rev_id, updated_at) VALUES (?, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE rev_id = VALUES(rev_id), updated_at = UTC_TIMESTAMP()");
        $q->execute([$slug, $id]);
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** The only body projection writer. Modes are draft publish, named publish, revert and repo publish.
 * The optional callback is a transaction failure injection point for the test suite.
 * @return array{changed: bool, drift: bool, rows_affected: int}
 */
function jdv_admin_apply_published(PDO $db, string $slug, ?int $revisionId = null,
    string $action = 'publish', ?array $repoFiles = null, ?callable $beforeWrite = null, bool $legacy = false): array
{
    if (!in_array($action, ['publish', 'revert', 'repo'], true)) throw new InvalidArgumentException('Invalid action.');
    if ($legacy) {
        throw new RuntimeException('Missing admin migration: sql/admin.sql.');
    }
    $noop = ['changed' => false, 'drift' => false, 'rows_affected' => 0];
    $db->beginTransaction();
    try {
        $row = jdv_admin_lock_exhibit($db, $slug);
        $current = jdv_admin_published($db, $slug);
        if (!$current) throw new RuntimeException('Import exhibit first.');
        $d = jdv_admin_table('admin_drafts');
        if ($action === 'repo') {
            if ($repoFiles === null) throw new InvalidArgumentException('Repo body required.');
            $body = array_replace($row, array_intersect_key($repoFiles, array_flip(['html', 'css', 'js'])));
            $revisionId = jdv_admin_append_revision($db, $slug, $body, 'repo', (int) $current['rev_id']);
        } elseif ($action === 'revert') {
            if ($current['action'] === 'revert') {
                $db->commit();
                return $noop;
            }
            $p = jdv_admin_table('admin_publishes');
            $q = $db->prepare("SELECT rev_id FROM $p WHERE slug = ? AND id < ? ORDER BY id DESC LIMIT 1");
            $q->execute([$slug, $current['id']]);
            $previous = $q->fetchColumn();
            $revisionId = $previous === false ? null : (int) $previous;
        } elseif ($revisionId === null) {
            $q = $db->prepare("SELECT rev_id FROM $d WHERE slug = ?");
            $q->execute([$slug]);
            $draft = $q->fetchColumn();
            $revisionId = $draft === false || $draft === null ? null : (int) $draft;
        }
        if ($revisionId === null || ($action !== 'repo' && $revisionId === (int) $current['rev_id'])) {
            $db->commit();
            return $noop;
        }
        $rev = jdv_admin_revision($db, $slug, $revisionId);
        if (jdv_admin_body_sha($rev) !== $rev['body_sha256']) throw new RuntimeException('Revision hash mismatch.');
        if ($action !== 'repo') {
            $published = jdv_admin_revision($db, $slug, (int) $current['rev_id']);
            jdv_admin_validate_markers($rev['html'], $published['html']);
        }
        jdv_admin_publish_record($db, $slug, $revisionId, $action === 'revert' ? 'revert' : 'publish');
        if ($beforeWrite !== null) $beforeWrite();
        $fields = jdv_admin_body_fields();
        $sets = implode(', ', array_map(static fn($f) => "$f = ?", $fields));
        $q = $db->prepare("UPDATE exhibits SET $sets WHERE slug = ?");
        $q->execute(array_merge(array_map(static fn($f) => $rev[$f], $fields), [$slug]));
        $affected = $q->rowCount();
        $q = $db->prepare("UPDATE $d SET rev_id = NULL, updated_at = UTC_TIMESTAMP() WHERE slug = ?");
        $q->execute([$slug]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $q = $db->prepare('SELECT * FROM exhibits WHERE slug = ?');
    $q->execute([$slug]);
    $after = $q->fetch(PDO::FETCH_ASSOC);
    $drift = !$after || jdv_admin_body_sha($after) !== $rev['body_sha256'];
    jdv_admin_action($db, $action === 'repo' ? 'system' : 'owner',
        $action === 'revert' ? 'revert' : 'publish', $drift ? 'fail' : 'ok', $slug, (string) $revisionId,
        $drift ? 'Operation failed' : null);
    return ['changed' => true, 'drift' => $drift, 'rows_affected' => $affected];
}

function jdv_admin_tables_exist(PDO $db): bool
{
    $q = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $count = 0;
    foreach (['admin_revisions', 'admin_publishes', 'admin_drafts', 'admin_actions', 'admin_jobs'] as $name) {
        $q->execute([trim(jdv_admin_table($name), '`')]);
        $count += (int) $q->fetchColumn() > 0 ? 1 : 0;
    }
    if ($count !== 0 && $count !== 5) throw new RuntimeException('Incomplete admin schema.');
    return $count === 5;
}

/** Persistent drift is determined from the projection and latest publish pointer. */
function jdv_admin_has_drift(PDO $db, string $slug): bool
{
    $published = jdv_admin_published($db, $slug);
    if (!$published) return false;
    $rev = jdv_admin_revision($db, $slug, (int) $published['rev_id']);
    $q = $db->prepare('SELECT * FROM exhibits WHERE slug = ?');
    $q->execute([$slug]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return !$row || jdv_admin_body_sha($row) !== $rev['body_sha256'];
}

/** Clear only the draft pointer. Revisions remain immutable. */
function jdv_admin_discard_draft(PDO $db, string $slug): bool
{
    $d = jdv_admin_table('admin_drafts');
    $q = $db->prepare("UPDATE $d SET rev_id = NULL WHERE slug = ? AND rev_id IS NOT NULL");
    $q->execute([$slug]);
    return $q->rowCount() > 0;
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/revisions.php';

function jdv_admin_edit_state(PDO $db, string $slug): array
{
    $q = $db->prepare('SELECT * FROM exhibits WHERE slug = ?');
    $q->execute([$slug]);
    if (!$q->fetch(PDO::FETCH_ASSOC) || !($publication = jdv_admin_published($db, $slug))) {
        throw new RuntimeException('Exhibit not found or not imported.');
    }
    $published = jdv_admin_revision($db, $slug, (int)$publication['rev_id']);
    $d = jdv_admin_table('admin_drafts');
    $q = $db->prepare("SELECT rev_id FROM $d WHERE slug = ?");
    $q->execute([$slug]);
    $id = $q->fetchColumn();
    $draft = $id ? jdv_admin_revision($db, $slug, (int)$id) : null;
    return ['published'=>$published, 'draft'=>$draft, 'publication'=>$publication,
        'drift'=>jdv_admin_has_drift($db, $slug)];
}

function jdv_admin_edit_changes(array $a, array $b): array
{
    return array_values(array_filter(jdv_admin_body_fields(), static fn($f) => $a[$f] !== $b[$f]));
}

function jdv_admin_edit_size(array $body): int
{
    return array_sum(array_map(static fn($f) => strlen($body[$f]), jdv_admin_body_fields()));
}

function jdv_admin_edit_summary(array $state, ?array $candidate): string
{
    $e = 'jdv_admin_escape';
    $pub = $state['published'];
    $status = $state['drift'] ? 'Published: revision ' . $pub['rev_no'] . ', live page drift detected'
        : 'Published: revision ' . $pub['rev_no'] . ', matches the live page';
    $body = '<p role="status">' . $e($status) . '</p>';
    if ($candidate !== null) {
        $fields = jdv_admin_edit_changes($pub, $candidate);
        $body .= '<p>Changed fields: ' . $e($fields ? implode(', ', $fields) : 'none') . '</p>'
            . '<dl><dt>Published</dt><dd>' . jdv_admin_edit_size($pub) . ' bytes · SHA-256 '
            . $e($pub['body_sha256']) . '</dd><dt>Selected</dt><dd>'
            . jdv_admin_edit_size($candidate) . ' bytes · SHA-256 '
            . $e(jdv_admin_body_sha($candidate)) . '</dd></dl>';
    }
    return $body;
}

function jdv_admin_edit_hidden(string $action, string $slug): string
{
    $e = 'jdv_admin_escape';
    return '<input type="hidden" name="action" value="' . $e($action) . '">'
        . '<input type="hidden" name="slug" value="' . $e($slug) . '">'
        . '<input type="hidden" name="csrf" value="' . $e(jdv_admin_csrf()) . '">';
}

function jdv_admin_edit_form(string $slug, array $state, ?array $typed = null, string $notice = '', bool $error = false): void
{
    $e = 'jdv_admin_escape';
    $pub = $state['published'];
    $draft = $state['draft'];
    $values = $typed ?? $draft ?? $pub;
    $body = '<h1>Edit ' . $e($pub['title']) . '</h1><nav><a target="_blank" href="?v=edit">Exhibits</a> · '
        . '<a target="_blank" href="?v=history&amp;slug=' . rawurlencode($slug) . '">History</a></nav>';
    if ($notice !== '') $body .= '<p role="' . ($error ? 'alert' : 'status') . '">' . $e($notice) . '</p>';
    $body .= jdv_admin_edit_summary($state, $draft);
    $body .= jdv_admin_editor_fields($slug, $state, $values) . jdv_admin_edit_guard();
    jdv_admin_layout('Edit exhibit', $body);
}

function jdv_admin_editor_fields(string $slug, array $state, array $values): string
{
    $e = 'jdv_admin_escape';
    $draft = $state['draft'];
    $body = '<form id="editor" method="post" action="/owner-admin/" target="_blank">'
        . '<input type="hidden" name="slug" value="' . $e($slug) . '">'
        . '<input type="hidden" name="csrf" value="' . $e(jdv_admin_csrf()) . '">';
    $labels = ['title'=>'Title', 'description'=>'Description', 'html'=>'HTML', 'css'=>'CSS', 'js'=>'JS',
        'source_name'=>'Source name', 'source_url'=>'Source URL', 'credit_line'=>'Credit line'];
    foreach ($labels as $field => $label) {
        $value = $e($values[$field] ?? '');
        $body .= '<p><label>' . $label . ' ';
        if (in_array($field, ['description', 'html', 'css', 'js'], true)) {
            // HTML removes the first newline immediately after a textarea start tag.
            $body .= '<textarea name="' . $field . '" rows="' . ($field === 'description' ? 3 : 12)
                . '" cols="60">' . "\n" . $value . '</textarea>';
        } else {
            $body .= '<input name="' . $field . '" value="' . $value . '">';
        }
        $body .= '</label></p>';
    }
    $body .= '<p><label>Embed theme default <select name="embed_theme_default">';
    foreach (['dark', 'light'] as $theme) {
        $body .= '<option value="' . $theme . '"' . (($values['embed_theme_default'] ?? '') === $theme ? ' selected' : '')
            . '>' . $theme . '</option>';
    }
    $body .= '</select></label></p>';
    foreach (['save_draft'=>'Save draft', 'publish'=>'Publish', 'revert'=>'Revert']
        + ($draft ? ['discard_draft'=>'Discard draft'] : []) as $action => $label) {
        $body .= '<button type="submit" name="action" value="' . $action . '">' . $label . '</button> ';
    }
    $body .= '<p id="edit-error" role="alert"></p></form>';
    return $body;
}

/** Keep the original form available until the server accepts the request. */
function jdv_admin_edit_guard(): string
{
    return <<<'HTML'
<script>
(function () {
  document.querySelectorAll('#editor, #edit-confirm').forEach(function (form) {
  var editor = form.id === 'editor';
  var error = form.querySelector('[role=alert]') || document.getElementById('confirm-error');
  function snapshot() {
    return JSON.stringify(Array.from(new FormData(form)).filter(function (pair) {
      return pair[0] !== 'action';
    }));
  }
  var initial = snapshot();
  document.addEventListener('click', function (event) {
    if (editor && event.target.closest('a') && snapshot() !== initial &&
        !confirm('You have unsaved changes. Leave the editor?')) event.preventDefault();
  });
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    var data = new FormData(form);
    if (event.submitter && event.submitter.name) data.set(event.submitter.name, event.submitter.value);
    error.textContent = '';
    form.inert = true;
    try {
      var response = await fetch(form.action, {method: 'POST', body: new URLSearchParams(data)});
      if (response.status === 404) {
        error.textContent = 'Your session may have expired. Your text is still here. Sign in again in another tab, then retry.';
        return;
      }
      if (!response.ok) throw new Error();
      var html = await response.text();
      document.open();
      document.write(html);
      document.close();
    } catch (_) {
      error.textContent = 'The request failed. Your text is still here. Check the result before retrying.';
    } finally {
      form.inert = false;
    }
  });
  });
})();
</script>
HTML;
}

function jdv_admin_edit_history(PDO $db, string $slug, array $state): void
{
    $e = 'jdv_admin_escape';
    $r = jdv_admin_table('admin_revisions');
    $q = $db->prepare("SELECT id, rev_no, origin, created_at, note, body_sha256 FROM $r WHERE slug = ? ORDER BY rev_no DESC");
    $q->execute([$slug]);
    $body = '<h1>History · ' . $e($state['published']['title']) . '</h1><p><a href="?v=edit&amp;slug='
        . rawurlencode($slug) . '">Edit exhibit</a></p>' . jdv_admin_edit_summary($state, null) . '<ol>';
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $rev) {
        $body .= '<li>Revision ' . (int)$rev['rev_no'] . ' · ' . $e($rev['origin']) . ' · '
            . $e($rev['created_at']) . ' · ' . $e($rev['note'] ?? '') . ' · ' . $e(substr($rev['body_sha256'], 0, 12));
        if ((int)$rev['id'] !== (int)$state['published']['id']) {
            $body .= '<form method="post" action="/owner-admin/">' . jdv_admin_edit_hidden('publish_revision', $slug)
                . '<input type="hidden" name="revision_id" value="' . (int)$rev['id'] . '">'
                . '<button type="submit">Publish this revision</button></form>';
        }
        $body .= '</li>';
    }
    jdv_admin_layout('Revision history', $body . '</ol>');
}

/** Resolve the same target that the engine will use, for the confirmation page. */
function jdv_admin_edit_target(PDO $db, string $slug, string $action, array $state, ?int $id): ?array
{
    if ($action === 'publish') return $state['draft'];
    if ($action === 'publish_revision') {
        if ($id === null) throw new InvalidArgumentException('Revision required.');
        return jdv_admin_revision($db, $slug, $id);
    }
    if ($state['publication']['action'] === 'revert') return null;
    $p = jdv_admin_table('admin_publishes');
    $q = $db->prepare("SELECT rev_id FROM $p WHERE slug = ? AND id < ? ORDER BY id DESC LIMIT 1");
    $q->execute([$slug, $state['publication']['id']]);
    $previous = $q->fetchColumn();
    return $previous ? jdv_admin_revision($db, $slug, (int)$previous) : null;
}

function jdv_admin_edit_post(PDO $db, string $slug, string $action): void
{
    $state = jdv_admin_edit_state($db, $slug);
    $pub = $state['published'];
    $hasTyped = array_key_exists('title', $_POST);
    if ($hasTyped && !isset($_POST['confirm_csrf'])) {
        $typed = [];
        foreach (jdv_admin_body_fields() as $field) {
            $typed[$field] = is_string($_POST[$field] ?? null) ? str_replace("\r\n", "\n", $_POST[$field]) : '';
        }
        $normalize = static function (array $body): array {
            foreach (jdv_admin_body_fields() as $field) $body[$field] = str_replace("\r\n", "\n", $body[$field]);
            return $body;
        };
        $base = $state['draft'] ?? $pub;
        $same = !jdv_admin_edit_changes($normalize($base), $typed);
        if (in_array($action, ['revert', 'discard_draft'], true) && !$same) {
            jdv_admin_edit_form($slug, $state, $typed, 'Unsaved changes kept. Save or publish them before continuing.', true);
            return;
        }
        if (in_array($action, ['save_draft', 'publish'], true)) {
            try {
                jdv_admin_validate_body($typed, $pub['html']);
                $matchesPub = !jdv_admin_edit_changes($normalize($pub), $typed);
                if (!$same && !$matchesPub) {
                    jdv_admin_save_draft($db, $slug, $typed, (int)$base['id']);
                }
                if ($action === 'save_draft') {
                    if (!$same && $matchesPub && $state['draft']) {
                        jdv_admin_discard_draft($db, $slug);
                    }
                    jdv_admin_action_result($db, $same || $matchesPub, 'owner', 'draft', $slug);
                    jdv_admin_edit_form($slug, jdv_admin_edit_state($db, $slug), null,
                        $same ? 'No changes to save; the public page has not changed' : ($matchesPub ? 'Draft discarded; the public page has not changed' : 'Draft saved; the public page has not changed'));
                    return;
                }
                if ($matchesPub) {
                    jdv_admin_action_result($db, true, 'owner', 'publish', $slug);
                    jdv_admin_edit_form($slug, $state, $typed, 'Already published.');
                    return;
                }
                $state = jdv_admin_edit_state($db, $slug);
            } catch (Throwable $ex) {
                jdv_admin_action($db, 'owner', 'draft', 'fail', $slug, null, 'Operation failed');
                jdv_admin_edit_form($slug, $state, $typed,
                    $ex instanceof InvalidArgumentException ? $ex->getMessage() : 'Draft could not be saved.', true);
                return;
            }
        }
    } elseif (in_array($action, ['save_draft', 'publish'], true)
        && !isset($_POST['confirm_csrf']) && !isset($_POST['revision_id'])) {
        jdv_admin_not_found('/owner-admin/');
        return;
    }
    if ($action === 'discard_draft') {
        try {
            $changed = jdv_admin_discard_draft($db, $slug);
        } catch (Throwable) {
            jdv_admin_action($db, 'owner', 'draft', 'fail', $slug, null, 'Operation failed');
            jdv_admin_edit_form($slug, $state, null, 'Draft could not be discarded.', true);
            return;
        }
        jdv_admin_action_result($db, !$changed, 'owner', 'draft', $slug);
        jdv_admin_edit_form($slug, jdv_admin_edit_state($db, $slug), null, $changed ? 'Draft discarded.' : 'No draft to discard.');
        return;
    }
    $id = filter_var($_POST['revision_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    if (isset($_POST['confirm_csrf'])) {
        $token = $_POST['confirm_csrf'];
        $pending = $_SESSION['edit_confirmation'] ?? null;
        unset($_SESSION['edit_confirmation']);
        if (!is_string($token) || !$pending || !hash_equals($pending['token'], $token)
            || $pending['slug'] !== $slug || $pending['action'] !== $action || $pending['id'] !== $id) {
            jdv_admin_not_found('/owner-admin/');
            return;
        }
        $target = jdv_admin_edit_target($db, $slug, $action, $state, $id);
        if ($pending['published'] !== (int)$pub['id'] || $pending['target'] !== ($target ? (int)$target['id'] : null)) {
            jdv_admin_action_result($db, true, 'owner', $action === 'revert' ? 'revert' : 'publish', $slug);
            jdv_admin_edit_form($slug, $state, null, 'Revision changed. Review and confirm again.', true);
            return;
        }
        try {
            $result = $target ? jdv_admin_apply_published($db, $slug, (int)$target['id'],
                $action === 'revert' ? 'revert' : 'publish') : ['changed'=>false, 'drift'=>false];
        } catch (InvalidArgumentException $ex) {
            jdv_admin_action($db, 'owner', $action === 'revert' ? 'revert' : 'publish',
                'fail', $slug, null, 'Operation failed');
            jdv_admin_edit_form($slug, $state, null, $ex->getMessage(), true);
            return;
        } catch (Throwable) {
            jdv_admin_action($db, 'owner', $action === 'revert' ? 'revert' : 'publish',
                'fail', $slug, null, 'Operation failed');
            jdv_admin_edit_form($slug, $state, null, 'Publication could not be updated.', true);
            return;
        }
        if (!$result['changed']) jdv_admin_action_result($db, true, 'owner', $action === 'revert' ? 'revert' : 'publish', $slug);
        jdv_admin_edit_form($slug, jdv_admin_edit_state($db, $slug), null,
            $result['drift'] ? 'Live page drift detected.' : ($result['changed'] ? 'Publication updated.' : 'Already published.'));
        return;
    }
    $target = jdv_admin_edit_target($db, $slug, $action, $state, $id);
    $token = bin2hex(random_bytes(32));
    $_SESSION['edit_confirmation'] = ['token'=>$token, 'slug'=>$slug, 'action'=>$action, 'id'=>$id,
        'published'=>(int)$pub['id'], 'target'=>$target ? (int)$target['id'] : null];
    $label = $action === 'revert' ? 'Revert' : 'Publish';
    $body = '<h1>Confirm ' . $label . ' · ' . jdv_admin_escape($pub['title']) . '</h1>'
        . '<p>Published revision ' . (int)$pub['rev_no'] . ' · '
        . ($target ? ($action === 'publish' ? 'Draft revision ' : 'Target revision ') . (int)$target['rev_no'] : 'No target revision') . '</p>'
        . jdv_admin_edit_summary($state, $target)
        . '<form id="edit-confirm" method="post" action="/owner-admin/" target="_blank">' . jdv_admin_edit_hidden($action, $slug)
        . ($id !== null ? '<input type="hidden" name="revision_id" value="' . $id . '">' : '')
        . '<input type="hidden" name="confirm_csrf" value="' . $token . '">'
        . '<button type="submit">Confirm ' . $label . '</button></form>'
        . '<p id="confirm-error" role="alert"></p><p><a href="?v=edit&amp;slug=' . rawurlencode($slug) . '">Cancel</a></p>'
        . ($action === 'publish' && $target ? '<details open><summary>Saved editor text</summary>'
            . jdv_admin_editor_fields($slug, $state, $target) . '</details>' : '')
        . jdv_admin_edit_guard();
    jdv_admin_layout('Confirm ' . $label, $body);
}

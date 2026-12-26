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

/** Status in words first; sizes and checksums on request. */
function jdv_admin_edit_summary(array $state, ?array $candidate): string
{
    $e = 'jdv_admin_escape';
    $pub = $state['published'];
    $status = $state['drift'] ? 'Published: revision ' . $pub['rev_no'] . ', live page drift detected'
        : 'Published: revision ' . $pub['rev_no'] . ', matches the live page';
    $body = '<p role="status">' . $e($status) . '</p>';
    return $candidate === null ? $body : $body . jdv_admin_edit_compare($pub, $candidate);
}

/** What a candidate revision changes against the published one. */
function jdv_admin_edit_compare(array $pub, array $candidate): string
{
    $fields = jdv_admin_edit_changes($pub, $candidate);
    return '<p>Changed fields: ' . jdv_admin_escape($fields ? implode(', ', $fields) : 'none') . '</p>'
        . jdv_admin_disclosure('Sizes and checksums', jdv_admin_summary([
            ['Published', jdv_admin_edit_size($pub) . ' bytes · SHA-256 ' . $pub['body_sha256']],
            ['Selected', jdv_admin_edit_size($candidate) . ' bytes · SHA-256 ' . jdv_admin_body_sha($candidate)],
        ]));
}

function jdv_admin_edit_state_heading(array $state): string
{
    return $state['drift'] ? 'The live page differs from what was published' : 'The live page matches what was published';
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
    $body = jdv_admin_reading_style() . '<div class="admin-reading"><h1>Edit ' . $e($pub['title']) . '</h1>'
        . '<nav aria-label="Exhibit"><a target="_blank" href="?v=edit">Exhibits</a> · '
        . '<a target="_blank" href="?v=history&amp;slug=' . rawurlencode($slug) . '">History</a></nav>';
    if ($notice !== '') $body .= '<p role="' . ($error ? 'alert' : 'status') . '">' . $e($notice) . '</p>';
    $body .= jdv_admin_card('<h2>' . jdv_admin_edit_state_heading($state) . '</h2>'
        . jdv_admin_edit_summary($state, null));
    $heading = $draft ? 'A saved draft is waiting; the public page has not changed' : 'No draft; edit the published page';
    $body .= jdv_admin_card('<h2>' . $heading . '</h2>'
        . ($draft ? jdv_admin_edit_compare($state['published'], $draft) : '')
        . jdv_admin_editor_fields($slug, $state, $values));
    jdv_admin_layout('Edit exhibit', $body . '</div>' . jdv_admin_edit_guard(), false);
}

function jdv_admin_editor_fields(string $slug, array $state, array $values): string
{
    $e = 'jdv_admin_escape';
    $draft = $state['draft'];
    $body = '<form id="editor" method="post" action="/owner-admin/" target="_blank">'
        . '<input type="hidden" name="slug" value="' . $e($slug) . '">'
        . '<input type="hidden" name="csrf" value="' . $e(jdv_admin_csrf()) . '">';
    $field = static function (string $name, string $label) use ($e, $values): string {
        $value = $e($values[$name] ?? '');
        // HTML removes the first newline immediately after a textarea start tag.
        $input = in_array($name, ['description', 'html', 'css', 'js'], true)
            ? '<textarea name="' . $name . '" rows="' . ($name === 'description' ? 3 : 12)
                . '" cols="60">' . "\n" . $value . '</textarea>'
            : '<input name="' . $name . '" value="' . $value . '">';
        return '<p><label>' . $label . ' ' . $input . '</label></p>';
    };
    foreach (['title'=>'Title', 'description'=>'Description', 'source_name'=>'Source name',
        'source_url'=>'Source URL', 'credit_line'=>'Credit line'] as $name => $label) $body .= $field($name, $label);
    $code = '';
    $changed = false;
    foreach (['html'=>'HTML', 'css'=>'CSS', 'js'=>'JS'] as $name => $label) {
        $code .= $field($name, $label);
        $changed = $changed || str_replace("\r\n", "\n", (string)($values[$name] ?? ''))
            !== str_replace("\r\n", "\n", (string)$state['published'][$name]);
    }
    $disclosure = jdv_admin_disclosure('Page code: HTML, CSS and JS', $code);
    // Changed code is part of what is being reviewed, so it starts open.
    $body .= $changed ? str_replace('<details class="admin-disclosure">', '<details class="admin-disclosure" open>', $disclosure)
        : $disclosure;
    $body .= '<p><label>Embed theme default <select name="embed_theme_default">';
    foreach (['dark', 'light'] as $theme) {
        $body .= '<option value="' . $theme . '"' . (($values['embed_theme_default'] ?? '') === $theme ? ' selected' : '')
            . '>' . $theme . '</option>';
    }
    $body .= '</select></label></p>';
    foreach (['save_draft'=>'Save draft', 'publish'=>'Publish', 'revert'=>'Revert']
        + ($draft ? ['discard_draft'=>'Discard draft'] : []) as $action => $label) {
        $body .= jdv_admin_button($label, $action === 'publish' ? 'primary' : 'secondary',
            ['name'=>'action', 'value'=>$action]) . ' ';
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
      // Not form.action: a control named "action" replaces that property on the form.
      var response = await fetch(form.getAttribute('action'), {method: 'POST', body: new URLSearchParams(data)});
      if (response.status === 404) {
        error.textContent = 'Your session may have expired. Your text is still here. Copy it, open /owner-admin/ in a new tab (reload once if it says Not Found), sign in if asked, then reopen the editor and paste it back.';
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
    $revisions = $q->fetchAll(PDO::FETCH_ASSOC);
    $body = jdv_admin_reading_style() . '<div class="admin-reading"><h1>History of ' . $e($state['published']['title']) . '</h1>'
        . '<p><a href="?v=edit&amp;slug=' . rawurlencode($slug) . '">Edit exhibit</a></p>'
        . jdv_admin_card('<h2>' . jdv_admin_edit_state_heading($state) . '</h2>' . jdv_admin_edit_summary($state, null))
        . '<h2>' . count($revisions) . (count($revisions) === 1 ? ' revision' : ' revisions, newest first') . '</h2>';
    $origins = ['seed'=>'first import', 'repo'=>'from the code repository', 'admin'=>'edited in admin'];
    foreach ($revisions as $rev) {
        $live = (int)$rev['id'] === (int)$state['published']['id'];
        $card = '<h3>Revision ' . (int)$rev['rev_no'] . ($live ? ', published now' : '') . '</h3>'
            . '<p>' . $e($origins[$rev['origin']] ?? $rev['origin']) . ' · ' . $e($rev['created_at']) . ' UTC'
            . (($rev['note'] ?? '') !== '' ? ' · ' . $e($rev['note']) : '') . '</p>'
            . jdv_admin_disclosure('Checksum', jdv_admin_summary([['SHA-256 starts', substr($rev['body_sha256'], 0, 12)]]),
                null, 'Checksum of revision ' . (int)$rev['rev_no']);
        if (!$live) {
            $card .= '<form method="post" action="/owner-admin/">' . jdv_admin_edit_hidden('publish_revision', $slug)
                . '<input type="hidden" name="revision_id" value="' . (int)$rev['id'] . '">'
                . jdv_admin_button('Publish this revision') . '</form>';
        }
        $body .= jdv_admin_card($card);
    }
    jdv_admin_layout('Revision history', $body . '</div>', false);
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
                    $discarded = false;
                    if (!$same && $matchesPub && $state['draft']) {
                        $discarded = jdv_admin_discard_draft($db, $slug);
                    }
                    $changed = !$same && !$matchesPub;
                    jdv_admin_action($db, 'owner', 'draft', $changed || $discarded ? 'ok' : 'noop', $slug, null,
                        $changed ? 'Draft saved' : ($discarded ? 'Draft discarded' : 'No draft change'));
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
                jdv_admin_action($db, 'owner', 'draft', 'fail', $slug, null,
                    $action === 'save_draft' ? 'Draft save failed' : 'Operation failed');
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
            jdv_admin_action($db, 'owner', 'draft', 'fail', $slug, null, 'Draft discard failed');
            jdv_admin_edit_form($slug, $state, null, 'Draft could not be discarded.', true);
            return;
        }
        jdv_admin_action($db, 'owner', 'draft', $changed ? 'ok' : 'noop', $slug, null,
            $changed ? 'Draft discarded' : 'No draft to discard');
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
    $heading = !$target ? 'There is no revision to ' . strtolower($label) . ' to'
        : 'Revision ' . (int)$target['rev_no'] . ' will replace revision ' . (int)$pub['rev_no'] . ' on the public page';
    $summary = '<h2>' . $heading . '</h2>'
        . '<p>Published revision ' . (int)$pub['rev_no'] . ' · '
        . ($target ? ($action === 'publish' ? 'Draft revision ' : 'Target revision ') . (int)$target['rev_no'] : 'No target revision') . '</p>'
        . jdv_admin_edit_summary($state, $target)
        . '<form id="edit-confirm" method="post" action="/owner-admin/" target="_blank">' . jdv_admin_edit_hidden($action, $slug)
        . ($id !== null ? '<input type="hidden" name="revision_id" value="' . $id . '">' : '')
        . '<input type="hidden" name="confirm_csrf" value="' . $token . '">'
        . jdv_admin_button('Confirm ' . $label, 'primary') . '</form>'
        . '<p id="confirm-error" role="alert"></p><p><a href="?v=edit&amp;slug=' . rawurlencode($slug) . '">Cancel</a></p>';
    $body = jdv_admin_reading_style() . '<div class="admin-reading"><h1>Confirm ' . $label . ' · ' . jdv_admin_escape($pub['title']) . '</h1>'
        . jdv_admin_card($summary)
        . ($action === 'publish' && $target ? jdv_admin_card('<details class="admin-disclosure" open><summary>Saved editor text</summary>'
            . jdv_admin_editor_fields($slug, $state, $target) . '</details>') : '')
        . '</div>' . jdv_admin_edit_guard();
    jdv_admin_layout('Confirm ' . $label, $body, false);
}

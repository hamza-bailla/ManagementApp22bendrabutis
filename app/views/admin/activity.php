<?php
/** Activity log: who changed what, with old and new values. */
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$typeFilter = preg_replace('/[^a-z_]/', '', (string)($_GET['type'] ?? ''));
$where = $typeFilter !== '' ? 'WHERE a.subject_type = ?' : '';
$params = $typeFilter !== '' ? [$typeFilter] : [];
$total = (int)fetchRow("SELECT COUNT(*) AS c FROM activity_logs a $where", $params)['c'];
$rows = fetchAllRows("SELECT a.id, u.name, a.action, a.subject_type, a.subject_id, a.old_values, a.new_values, a.created_at
    FROM activity_logs a JOIN users u ON u.id = a.actor_id $where ORDER BY a.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params);
$types = array_column(fetchAllRows('SELECT DISTINCT subject_type FROM activity_logs ORDER BY subject_type'), 'subject_type');

/** Show only the fields that changed. */
$describe = static function (?string $oldJson, ?string $newJson): string {
    $old = $oldJson ? (json_decode($oldJson, true) ?: []) : [];
    $new = $newJson ? (json_decode($newJson, true) ?: []) : [];
    $parts = [];
    foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
        $before = array_key_exists($key, $old) ? json_encode($old[$key], JSON_UNESCAPED_UNICODE) : null;
        $after = array_key_exists($key, $new) ? json_encode($new[$key], JSON_UNESCAPED_UNICODE) : null;
        if ($before === $after) {
            continue;
        }
        $parts[] = $key . ': ' . ($before ?? '∅') . ' → ' . ($after ?? '∅');
    }
    return implode("\n", $parts);
};
?>
<section class="admin-panel">
  <div class="panel-heading"><h2><?= e(t('Administrative history')) ?></h2>
    <form method="get" class="inline-filter"><input type="hidden" name="section" value="activity">
      <select name="type"><option value=""><?= e(t('All record types')) ?></option><?php foreach ($types as $type): ?><option value="<?= e($type) ?>" <?= $type === $typeFilter ? 'selected' : '' ?>><?= e($type) ?></option><?php endforeach; ?></select>
      <button class="button button-soft"><?= e(t('Filter')) ?></button></form></div>
  <?php if (!$rows): ?><div class="admin-empty"><?= e(t('No records to show yet.')) ?></div><?php else: ?>
  <div class="admin-table-scroll"><table class="admin-table">
    <thead><tr><th><?= e(t('Date')) ?></th><th><?= e(t('By')) ?></th><th><?= e(t('Action')) ?></th><th><?= e(t('Record')) ?></th><th><?= e(t('Changes')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr><td><?= e(substr((string)$row['created_at'], 0, 16)) ?></td><td><?= e($row['name']) ?></td><td><?= e(str_replace('_', ' ', $row['action'])) ?></td>
        <td><?= e($row['subject_type'] . ' #' . $row['subject_id']) ?></td><td><pre class="change-list"><?= e($describe($row['old_values'], $row['new_values'])) ?></pre></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="budget-pagination"><span><?= e(t('Page {page} of {pages}', ['page' => $page, 'pages' => max(1, (int)ceil($total / $perPage))])) ?></span>
    <?php if ($page > 1): ?><a class="button button-soft" href="/admin?section=activity&amp;type=<?= e($typeFilter) ?>&amp;page=<?= $page - 1 ?>">←</a><?php endif; ?>
    <?php if ($page * $perPage < $total): ?><a class="button button-soft" href="/admin?section=activity&amp;type=<?= e($typeFilter) ?>&amp;page=<?= $page + 1 ?>">→</a><?php endif; ?></div>
  <?php endif; ?>
</section>

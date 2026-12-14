<?php
/** Shared events calendar (read-only for employees): month grid, week, or list, with a "my events" filter. */
$mode = in_array($_GET['view'] ?? '', ['month', 'week', 'list'], true) ? $_GET['view'] : 'month';
$monthKey = isValidMonth((string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
$anchor = isValidDate((string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : date('Y-m-d');
$mine = ($_GET['mine'] ?? '') === '1';

if ($mode === 'week') {
    $from = date('Y-m-d', strtotime('monday this week', strtotime($anchor)));
    $to = date('Y-m-d', strtotime($from . ' +6 days'));
} elseif ($mode === 'list') {
    $from = date('Y-m-d');
    $to = date('Y-m-d', strtotime('+6 months'));
} else {
    $from = $monthKey . '-01';
    $to = date('Y-m-t', strtotime($from));
}

$sql = 'SELECT e.id, e.title, e.category, e.event_date, e.start_time, e.end_time, e.place, e.description,
        GROUP_CONCAT(u.name ORDER BY u.name SEPARATOR ", ") AS responsible,
        MAX(a.user_id = ?) AS is_mine
    FROM events e
    LEFT JOIN event_assignments a ON a.event_id = e.id
    LEFT JOIN users u ON u.id = a.user_id
    WHERE e.event_date BETWEEN ? AND ?
    GROUP BY e.id' . ($mine ? ' HAVING is_mine = 1' : '') . '
    ORDER BY e.event_date, e.start_time';
$events = fetchAllRows($sql, [$user['id'], $from, $to]);
$byDate = [];
foreach ($events as $event) {
    $byDate[$event['event_date']][] = $event;
}

$link = static function (array $changes) use ($mode, $monthKey, $anchor, $mine): string {
    $params = array_merge(['view' => $mode, 'month' => $monthKey, 'date' => $anchor], $mine ? ['mine' => '1'] : [], $changes);
    return '/events?' . http_build_query(array_filter($params, static fn($v) => $v !== null));
};

renderAppStart($user, t('Events & workshops'), 'events');
?>
<div class="admin-page-heading"><div><span class="eyebrow"><?= e(t('STAFF WORKSPACE')) ?></span><h1><?= e(t('Events & workshops')) ?></h1><p><?= e(t('Shared events and workshops for the team.')) ?></p></div></div>

<section class="admin-panel">
  <div class="event-toolbar">
    <div class="event-tabs">
      <?php foreach (['month' => t('Month'), 'week' => t('Week'), 'list' => t('List')] as $key => $label): ?>
        <a class="<?= $mode === $key ? 'active' : '' ?>" href="<?= e($link(['view' => $key])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="inline-filter">
      <?php if ($mode === 'month'): $prev = date('Y-m', strtotime($from . ' -1 month')); $next = date('Y-m', strtotime($from . ' +1 month')); ?>
        <a class="button button-soft" href="<?= e($link(['month' => $prev])) ?>">←</a><strong><?= e(formatMonth($monthKey)) ?></strong><a class="button button-soft" href="<?= e($link(['month' => $next])) ?>">→</a>
      <?php elseif ($mode === 'week'): ?>
        <a class="button button-soft" href="<?= e($link(['date' => date('Y-m-d', strtotime($from . ' -7 days'))])) ?>">←</a><strong><?= e(formatDay($from) . ' – ' . formatDay($to)) ?></strong><a class="button button-soft" href="<?= e($link(['date' => date('Y-m-d', strtotime($from . ' +7 days'))])) ?>">→</a>
      <?php endif; ?>
      <a class="button <?= $mine ? 'button-primary' : 'button-soft' ?>" href="<?= e($link(['mine' => $mine ? null : '1'])) ?>"><?= e(t('My events')) ?></a>
    </div>
  </div>

  <?php if ($mode === 'month'): ?>
    <div class="calendar-grid" role="grid">
      <?php for ($d = 1; $d <= 7; $d++): ?><div class="calendar-head"><?= e(weekdayShort($d)) ?></div><?php endfor; ?>
      <?php
      $start = new DateTimeImmutable($from);
      $gridStart = $start->modify('-' . ((int)$start->format('N') - 1) . ' days');
      $gridEnd = (new DateTimeImmutable($to))->modify('+' . (7 - (int)(new DateTimeImmutable($to))->format('N')) . ' days');
      for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')):
          $date = $day->format('Y-m-d'); ?>
        <div class="calendar-cell <?= substr($date, 0, 7) !== $monthKey ? 'outside' : '' ?> <?= $date === date('Y-m-d') ? 'today' : '' ?>">
          <span class="calendar-day"><?= $day->format('j') ?></span>
          <?php foreach ($byDate[$date] ?? [] as $event): ?>
            <span class="calendar-event <?= (int)$event['is_mine'] ? 'mine' : '' ?>" title="<?= e($event['title'] . ($event['place'] ? ' · ' . $event['place'] : '')) ?>"><?= $event['start_time'] ? e(substr($event['start_time'], 0, 5)) . ' ' : '' ?><?= e($event['title']) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endfor; ?>
    </div>
  <?php endif; ?>

  <?php if (!$events): ?>
    <div class="admin-empty"><?= e(t('No events found for these dates.')) ?></div>
  <?php else: ?>
    <div class="event-list">
      <?php foreach ($events as $event): ?>
        <article class="event-record">
          <div class="event-date"><strong><?= e(date('d', strtotime($event['event_date']))) ?></strong><span><?= e(monthShort((int)date('n', strtotime($event['event_date'])))) ?></span></div>
          <div class="event-details">
            <div class="record-top"><span class="tag tag-red"><?= e($event['category'] ?? t('Event')) ?></span>
              <time><?= e($event['start_time'] ? substr($event['start_time'], 0, 5) : t('All day')) ?><?= $event['end_time'] ? ' – ' . e(substr($event['end_time'], 0, 5)) : '' ?></time></div>
            <h2><?= e($event['title']) ?><?= (int)$event['is_mine'] ? ' <span class="tag tag-gray">' . e(t('You are responsible')) . '</span>' : '' ?></h2>
            <?php if ($event['description']): ?><p><?= nl2br(e($event['description'])) ?></p><?php endif; ?>
            <div class="record-meta"><?= e($event['place'] ?? t('Place not set')) ?><?= $event['responsible'] ? ' · ' . e(t('Responsible')) . ': ' . e($event['responsible']) : '' ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php renderAppEnd();

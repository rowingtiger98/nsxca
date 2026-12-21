<?php
/** @var ?array $r summary from MembershipReport::summarize  @var ?int $fetched  @var ?string $error */
$r ??= null;
$fetched ??= null;
$csv = fn (string $list) => url('/admin/reports/membership/export?list=' . $list);
$day = fn (?string $d) => $d ? date('M j, Y', strtotime($d)) : '';
$auto = fn (string $level) => stripos($level, 'auto-renew') !== false; ?>
<section class="page-head container" style="padding-bottom:20px">
    <p class="eyebrow"><a href="<?= url('/account#admin-tools') ?>">My NSXCA Admin Tools</a> · <a href="<?= url('/admin/reports') ?>">Reports</a></p>
    <h1>Membership</h1>
    <?php if ($r): ?>
        <div class="report-source">
            <p class="muted">From Wild Apricot, as of <?= e(date('M j, Y \a\t g:i A', $fetched)) ?>. Numbers are kept for an hour; refreshing takes about 15 seconds.</p>
            <form method="post" action="<?= url('/admin/reports/membership/refresh') ?>" data-refresh-form>
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit">Refresh now</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<section class="container report" style="padding-bottom:96px">
    <?php if ($error): ?>
        <div class="form-error">The membership numbers couldn’t be loaded from Wild Apricot: <?= e($error) ?> Reload the page to try again.</div>
    <?php else: ?>

    <dl class="report-stats">
        <div><dt>Current members</dt><dd><?= number_format($r['current']) ?></dd><p class="muted"><?= number_format($r['pendingRenew']) ?> of them waiting on a renewal payment</p></div>
        <div><dt>Lapsed</dt><dd><?= number_format($r['lapsed']) ?></dd><p class="muted"><?= number_format(count($r['lapsedRecent'])) ?> lapsed in the last 6 months</p></div>
        <div><dt>Renewals due in 30 days</dt><dd><?= number_format($r['renew30']) ?></dd><p class="muted"><?= number_format($r['renew60']) ?> in 60 days, <?= number_format($r['renew90']) ?> in 90</p></div>
        <div><dt>Joined in <?= date('Y') ?></dt><dd><?= number_format($r['joinedThisYear']) ?></dd><p class="muted"><?= number_format($r['pendingNew']) ?> new applications not yet paid</p></div>
    </dl>

    <div class="report-grid">
        <div class="panel"><?= partial('partials/report-bars', ['bars' => $r['byLevel'], 'caption' => 'Current members by level', 'of' => $r['current']]) ?></div>
        <div class="panel"><?= partial('partials/report-bars', ['bars' => $r['byRegion'], 'caption' => 'Current members by region', 'of' => $r['current']]) ?></div>
    </div>

    <div class="panel report-wide">
        <?= partial('partials/report-columns', ['cols' => $r['joinYears'], 'caption' => 'Members who joined each year (current and lapsed)']) ?>
        <p class="muted report-note">Uses the NSXCA member-since date where it was carried over from before Wild Apricot, otherwise Wild Apricot’s own. People who joined, lapsed and rejoined count in the year they first joined.</p>
    </div>

    <div class="panel report-wide">
        <?= partial('partials/report-columns', ['cols' => $r['joinMonths'], 'caption' => 'Members who joined in the last 12 months', 'fmt' => fn ($m) => date('M', strtotime($m . '-01')) . (substr($m, 5) === '01' ? ' ' . substr($m, 0, 4) : '')]) ?>
    </div>

    <div class="report-grid">
        <div class="panel">
            <?= partial('partials/report-bars', ['bars' => array_slice($r['byState'], 0, 15, true), 'caption' => 'Current US members by state (top 15)']) ?>
            <?php if (count($r['byState']) > 15): ?>
                <details class="report-more">
                    <summary>All <?= count($r['byState']) ?> states and territories</summary>
                    <?= partial('partials/report-bars', ['bars' => $r['byState'], 'caption' => 'Current US members by state']) ?>
                </details>
            <?php endif; ?>
        </div>
        <div class="panel">
            <?= partial('partials/report-bars', ['bars' => $r['byCountry'], 'caption' => 'Current members outside the US']) ?>
            <?php if (!$r['byCountry']): ?><p class="muted">None.</p><?php endif; ?>
        </div>
    </div>

    <section class="panel report-list" id="renewing">
        <div class="report-list-head">
            <h2>Renewals due in the next 90 days</h2>
            <a class="btn btn-ghost btn-sm" href="<?= $csv('renewing') ?>"><?= icon('download') ?> Download spreadsheet</a>
        </div>
        <p class="muted">Members on an auto-renew level are marked; Wild Apricot renews them unless their card fails.</p>
        <?php if ($r['renewing']): ?>
            <div class="table-scroll">
                <table class="report-table">
                    <thead><tr><th>Renews</th><th>Name</th><th>Email</th><th>Level</th><th>Region</th></tr></thead>
                    <tbody>
                        <?php foreach ($r['renewing'] as $x): ?>
                            <tr>
                                <td class="nowrap"><?= e($day($x['renewal'])) ?></td>
                                <td><?= e($x['name']) ?></td>
                                <td><a href="mailto:<?= e($x['email']) ?>"><?= e($x['email']) ?></a></td>
                                <td><?= e(preg_replace('/\s*\(with auto-renew\)/i', '', $x['level'])) ?><?php if ($auto($x['level'])): ?> <span class="tag">Auto-renews</span><?php endif; ?></td>
                                <td><?= e($x['region']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="muted">No renewals are due in the next 90 days.</p>
        <?php endif; ?>
    </section>

    <section class="panel report-list" id="lapsed">
        <div class="report-list-head">
            <h2>Lapsed in the last 6 months</h2>
            <a class="btn btn-ghost btn-sm" href="<?= $csv('lapsed') ?>"><?= icon('download') ?> Download spreadsheet</a>
        </div>
        <p class="muted">People whose membership ran out recently: the best candidates for a “come back” note.</p>
        <?php if ($r['lapsedRecent']): ?>
            <div class="table-scroll">
                <table class="report-table">
                    <thead><tr><th>Lapsed</th><th>Name</th><th>Email</th><th>Level</th><th>Region</th></tr></thead>
                    <tbody>
                        <?php foreach ($r['lapsedRecent'] as $x): ?>
                            <tr>
                                <td class="nowrap"><?= e($day($x['renewal'])) ?></td>
                                <td><?= e($x['name']) ?></td>
                                <td><a href="mailto:<?= e($x['email']) ?>"><?= e($x['email']) ?></a></td>
                                <td><?= e(preg_replace('/\s*\(with auto-renew\)/i', '', $x['level'])) ?></td>
                                <td><?= e($x['region']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="muted">Nobody lapsed in the last 6 months.</p>
        <?php endif; ?>
    </section>

    <p class="report-footer"><a href="<?= $csv('current') ?>"><?= icon('download') ?> Download all <?= number_format($r['current']) ?> current members as a spreadsheet</a></p>
    <?php endif; ?>
</section>

<?php

declare(strict_types=1);

if (!defined('TRAILCART_VIEW')) {
    http_response_code(403);
    exit;
}

/** @var list<array<string, mixed>> $events */
/** @var list<string> $eventTypes */
$statusFilter = (string) ($statusFilter ?? '');
$eventTypeFilter = (string) ($eventTypeFilter ?? '');
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);
$activeAdminTab = 'webhooks';
$statuses = ['received', 'processing', 'processed', 'failed', 'ignored'];
?>
<section class="mx-auto max-w-6xl px-4 sm:px-6 py-10 sm:py-12">
    <?php require dirname(__DIR__) . '/_nav.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-[#c47d3b]">Read-Only Monitoring</p>
            <h1 class="mt-1 font-display text-3xl font-bold tracking-tight text-[#1f3a2e]">Webhook Events</h1>
            <p class="mt-1 text-sm text-[#525a55]">Read-only audit log. Original webhook signatures are not stored, so unsafe manual replay is intentionally disabled.</p>
        </div>
        <p class="text-sm text-[#525a55]"><?= $total ?> events</p>
    </div>

    <form method="GET" action="/admin/webhooks" class="mt-5 flex flex-wrap items-end gap-3 rounded-2xl border border-[#ddd7cb] bg-white p-4 shadow-sm">
        <div>
            <label for="wh-status" class="block text-xs font-medium text-[#5d6560]">Processing Status</label>
            <select id="wh-status" name="status" class="mt-1 rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                <option value="">All</option>
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="wh-type" class="block text-xs font-medium text-[#5d6560]">Event Type</label>
            <select id="wh-type" name="event_type" class="mt-1 rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm focus:border-[#2e5241] focus:outline-none">
                <option value="">All</option>
                <?php foreach ($eventTypes as $t): ?>
                    <option value="<?= e($t) ?>" <?= $eventTypeFilter === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="rounded-lg bg-[#1f3a2e] px-4 py-2 text-sm font-semibold text-white hover:bg-[#2e5241] transition">Filter</button>
        <a href="/admin/webhooks" class="rounded-lg border border-[#cfc8ba] px-3 py-2 text-sm text-[#4a524d] hover:bg-[#f5f3ee] transition">Reset</a>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-[#ddd7cb] bg-white shadow-sm">
        <table class="min-w-full divide-y divide-[#e8e3d9] text-sm">
            <thead class="bg-[#f5f3ee] text-left text-xs font-semibold uppercase tracking-wider text-[#5d6560]">
                <tr>
                    <th class="px-4 py-3">Event ID</th>
                    <th class="px-4 py-3">Gateway</th>
                    <th class="px-4 py-3">Event Type</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Received</th>
                    <th class="px-4 py-3">Processed</th>
                    <th class="px-4 py-3">Note / Error</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#efeae1] text-xs">
                <?php if ($events === []): ?>
                    <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-[#525a55]">No webhook events recorded for this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($events as $ev): ?>
                        <tr class="hover:bg-[#faf8f4]">
                            <td class="px-4 py-3 font-mono"><?= e((string) $ev['event_id']) ?></td>
                            <td class="px-4 py-3 uppercase"><?= e((string) $ev['gateway']) ?></td>
                            <td class="px-4 py-3 font-mono"><?= e((string) $ev['event_type']) ?></td>
                            <td class="px-4 py-3 font-semibold uppercase"><?= e((string) $ev['processing_status']) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap"><?= e((string) $ev['received_at']) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap"><?= e((string) ($ev['processed_at'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-[#6a726d]"><?= e((string) ($ev['error_message'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pagination" class="mt-6 flex items-center justify-center gap-2">
            <?php if ($page > 1): ?>
                <a href="/admin/webhooks?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'event_type' => $eventTypeFilter, 'page' => $page - 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Previous</a>
            <?php endif; ?>
            <span class="px-3 text-sm text-[#525a55]">Page <?= $page ?> of <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
                <a href="/admin/webhooks?<?= e(http_build_query(array_filter(['status' => $statusFilter, 'event_type' => $eventTypeFilter, 'page' => $page + 1]))) ?>" class="rounded-lg border border-[#cfc8ba] bg-white px-4 py-2 text-sm text-[#1f3a2e]">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>

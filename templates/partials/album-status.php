<?php /** @var array $p a photo */
[$label, $cls] = match ($p['status']) {
    'pending'  => ['Waiting for approval', 'tag-wait'],
    'approved' => ['On User Images', 'tag-ok'],
    'denied'   => ['Not approved', 'tag-no'],
    default    => ['Only you', ''],
}; ?>
<span class="tag <?= $cls ?>"><?= $label ?></span>

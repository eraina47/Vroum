<?php
$items = is_array($breadcrumbs ?? null) ? $breadcrumbs : [];
if (count($items) > 1):
?>
<nav class="v-breadcrumb" aria-label="Fil d'Ariane">
    <ol>
        <?php foreach ($items as $index => $item): ?>
            <?php $last = $index === array_key_last($items); ?>
            <li<?= $last ? ' aria-current="page"' : '' ?>>
                <?php if (!$last && is_string($item['url'] ?? null)): ?>
                    <a href="<?= \Vroum\Support\View::escape($item['url']) ?>"><?= \Vroum\Support\View::escape($item['label']) ?></a>
                <?php else: ?>
                    <span><?= \Vroum\Support\View::escape($item['label']) ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
<?php endif; ?>

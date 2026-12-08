<?php
$feedbackType = match ($feedback['state'] ?? 'info') {
    'error' => 'danger',
    'success' => 'success',
    'warning' => 'warning',
    'empty' => 'secondary',
    default => 'info',
};
?>
<div class="alert alert-<?= $feedbackType ?>" role="status">
    <?= \Vroum\Support\View::escape($feedback['message'] ?? '') ?>
</div>

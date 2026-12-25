<?php
isset($this, $field) or exit;
$this->addJs('/app/assets/js/design-project-order.js');
?>
<div data-control="design-project-order">
    <input type="hidden" name="<?= e($field->getName()) ?>" value="<?= e($value) ?>">
    <p class="text-muted" data-empty>Отметьте кейсы, чтобы задать порядок.</p>
    <ol class="list-group" aria-label="Порядок выбранных кейсов"></ol>
    <template>
        <li class="list-group-item d-flex align-items-center gap-2 py-2">
            <span data-handle class="d-flex align-items-center gap-2 flex-grow-1" style="cursor: grab; touch-action: none">
                <i class="icon-bars text-muted" aria-hidden="true"></i>
                <span data-position class="text-muted"></span>
                <span data-title></span>
            </span>
            <button type="button" class="btn btn-sm btn-default" data-up aria-label="Переместить вверх">↑</button>
            <button type="button" class="btn btn-sm btn-default" data-down aria-label="Переместить вниз">↓</button>
        </li>
    </template>
</div>

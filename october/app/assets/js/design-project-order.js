oc.registerControl('design-project-order', class extends oc.ControlBase {
    connect() {
        this.input = this.element.querySelector('input');
        this.list = this.element.querySelector('ol');
        this.choices = $(this.element.closest('form')).find('[data-field-name="dp_portfolio_cases"]');
        this.choices.on('change', this.proxy(this.updateSelection));
        this.listen('click', 'button', this.move);
        this.sortable = Sortable.create(this.list, {
            handle: '[data-handle]',
            animation: 130,
            onEnd: () => this.updateOrder(true)
        });
        this.updateSelection();
    }

    disconnect() {
        this.choices.off('change', this.proxy(this.updateSelection));
        this.sortable.destroy();
    }

    updateSelection(event) {
        // Keep the saved order, append new selections and forget unchecked cases.
        const checked = this.choices.find('input[type=checkbox]:checked').get();
        const positions = new Map(this.input.value.split(',').map((id, i) => [id, i]));
        const rank = box => positions.get(box.value) ?? Infinity;
        checked.sort((a, b) => rank(a) - rank(b));
        const template = this.element.querySelector('template');
        this.list.replaceChildren(...checked.map(box => {
            const row = template.content.firstElementChild.cloneNode(true);
            row.dataset.id = box.value;
            row.querySelector('[data-title]').textContent = box.labels[0].textContent.trim();
            return row;
        }));
        this.element.querySelector('[data-empty]').hidden = checked.length > 0;
        this.updateOrder(!!event);
    }

    move(event) {
        const button = event.delegateTarget;
        const row = button.closest('li');
        if (button.hasAttribute('data-up')) {
            row.previousElementSibling?.before(row);
        } else {
            row.nextElementSibling?.after(row);
        }
        this.updateOrder(true);
        button.focus();
    }

    updateOrder(notify) {
        const rows = Array.from(this.list.children);
        rows.forEach((row, i) => {
            row.querySelector('[data-position]').textContent = (i + 1) + '.';
            row.querySelector('[data-up]').disabled = i === 0;
            row.querySelector('[data-down]').disabled = i === rows.length - 1;
        });
        const order = rows.map(row => row.dataset.id).join(',');
        if (order === this.input.value) return;
        this.input.value = order;
        if (notify) this.input.dispatchEvent(new Event('change', {bubbles: true}));
    }
});

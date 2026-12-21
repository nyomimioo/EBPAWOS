import './bootstrap';

const alertStyles = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    error: 'border-red-200 bg-red-50 text-red-800',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    info: 'border-blue-200 bg-blue-50 text-blue-900',
};

window.EBPAWOSMessages = {
    show({ type = 'info', title = '', message = '', container = document.body } = {}) {
        const normalizedType = String(type).toLowerCase();
        const alertType = Object.prototype.hasOwnProperty.call(alertStyles, normalizedType)
            ? normalizedType
            : 'info';
        const alert = document.createElement('div');
        alert.className = `mb-4 flex items-start justify-between gap-4 rounded-lg border px-4 py-3 text-sm ${alertStyles[alertType]}`;
        alert.setAttribute('role', alertType === 'error' ? 'alert' : 'status');
        alert.setAttribute('aria-live', alertType === 'error' ? 'assertive' : 'polite');
        alert.dataset.systemMessage = '';
        alert.dataset.messageType = alertType;

        const content = document.createElement('div');
        content.className = 'min-w-0 flex-1';
        if (title) {
            const heading = document.createElement('p');
            heading.className = 'font-semibold';
            heading.textContent = String(title);
            content.appendChild(heading);
        }

        const body = document.createElement('p');
        body.className = title ? 'mt-1' : '';
        body.textContent = String(message);
        content.appendChild(body);

        const dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.className = 'shrink-0 rounded p-1 opacity-70 transition hover:bg-black/5 hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-current';
        dismiss.setAttribute('aria-label', 'Dismiss alert');
        dismiss.textContent = '×';
        dismiss.addEventListener('click', () => alert.remove(), { once: true });

        alert.append(content, dismiss);
        container.appendChild(alert);
        return alert;
    },
};

document.addEventListener('DOMContentLoaded', () => {
    document.addEventListener('click', (event) => {
        const dismissButton = event.target.closest('[data-dismiss-alert]');
        dismissButton?.closest('[data-system-message]')?.remove();
    });

    const addressFields = [
        {
            id: 'country_id',
            url: '/address-locations/countries',
            placeholder: 'Select Country',
        },
        {
            id: 'region_id',
            url: (id) => `/address-locations/countries/${id}/regions`,
            placeholder: 'Select Region / State',
        },
        {
            id: 'city_id',
            url: (id) => `/address-locations/regions/${id}/cities`,
            placeholder: 'Select City',
        },
        {
            id: 'township_id',
            url: (id) => `/address-locations/cities/${id}/townships`,
            placeholder: 'Select Township',
        },
        {
            id: 'ward_id',
            url: (id) => `/address-locations/townships/${id}/wards`,
            placeholder: 'Select Ward',
        },
        {
            id: 'street_id',
            url: (id) => `/address-locations/wards/${id}/streets`,
            placeholder: 'Select Street',
        },
    ];

    const selects = addressFields.map((field) =>
        document.getElementById(field.id)
    );

    if (selects.some((select) => !select)) {
        return;
    }

    function resetSelect(select, placeholder) {
        select.innerHTML = '';

        const option = document.createElement('option');
        option.value = '';
        option.textContent = placeholder;

        select.appendChild(option);
        select.disabled = true;
    }

    async function loadOptions(index, parentId = null, selectedId = null) {
        const field = addressFields[index];
        const select = selects[index];

        resetSelect(select, field.placeholder);

        const url = typeof field.url === 'function'
            ? field.url(parentId)
            : field.url;

        try {
            const response = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error(`Failed to load ${field.id}`);
            }

            const items = await response.json();

            items.forEach((item) => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.name;

                if (String(item.id) === String(selectedId)) {
                    option.selected = true;
                }

                select.appendChild(option);
            });

            select.disabled = false;

            if (selectedId && select.value === String(selectedId)) {
                if (index < selects.length - 1) {
                    await loadOptions(
                        index + 1,
                        selectedId,
                        selects[index + 1].dataset.selected
                    );
                }
            }
        } catch (error) {
            console.error(error);
        }
    }

    selects.forEach((select, index) => {
        select.addEventListener('change', async () => {
            for (let next = index + 1; next < selects.length; next++) {
                resetSelect(
                    selects[next],
                    addressFields[next].placeholder
                );
            }

            if (select.value && index < selects.length - 1) {
                await loadOptions(index + 1, select.value);
            }
        });
    });

    loadOptions(0, null, selects[0].dataset.selected || null);
});

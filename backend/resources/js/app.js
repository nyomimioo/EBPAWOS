import './bootstrap';

document.addEventListener('DOMContentLoaded', () => {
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

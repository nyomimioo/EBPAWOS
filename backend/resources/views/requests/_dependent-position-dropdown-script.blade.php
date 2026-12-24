<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-dependent-position-select]').forEach(function (positionSelect) {
        const parentSelect = document.getElementById(positionSelect.dataset.parentId);
        const status = document.getElementById(positionSelect.dataset.statusId);
        const retryButton = document.getElementById(positionSelect.dataset.retryId);
        const urlTemplate = positionSelect.dataset.urlTemplate;
        let activeRequest = null;

        if (!parentSelect || !status || !retryButton || !urlTemplate) return;

        async function loadPositions(restoreSelection) {
            const departmentId = parentSelect.value;

            if (activeRequest) activeRequest.abort();
            activeRequest = null;
            positionSelect.replaceChildren(new Option(
                departmentId ? 'Loading active positions...' : 'Select a department first',
                ''
            ));
            positionSelect.disabled = true;
            retryButton.hidden = true;
            status.textContent = departmentId
                ? 'Loading active positions...'
                : 'Select a department to load available positions.';

            if (!departmentId) return;

            const controller = new AbortController();
            activeRequest = controller;

            try {
                const url = urlTemplate.replace(
                    'DEPARTMENT_ID',
                    encodeURIComponent(departmentId)
                );
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal
                });

                if (!response.ok) throw new Error('Position lookup failed.');

                const positions = await response.json();
                if (!Array.isArray(positions)) throw new Error('Invalid position response.');

                positionSelect.replaceChildren(new Option(
                    positions.length
                        ? 'Select an active position'
                        : 'No active positions available for this department.',
                    ''
                ));
                positions.forEach(function (position) {
                    positionSelect.add(new Option(position.label, position.value));
                });

                if (positions.length === 0) {
                    status.textContent = 'No active positions available for this department.';
                    return;
                }

                positionSelect.disabled = false;
                status.textContent = 'Select an active position in this department.';

                const selectedValue = positionSelect.dataset.selectedValue;
                if (restoreSelection && selectedValue) {
                    const hasSelection = Array.from(positionSelect.options)
                        .some(option => option.value === selectedValue);
                    if (hasSelection) positionSelect.value = selectedValue;
                }
            } catch (error) {
                if (error.name === 'AbortError') return;

                positionSelect.replaceChildren(new Option('Unable to load positions', ''));
                positionSelect.disabled = true;
                status.textContent = 'Positions could not be loaded. Please try again.';
                retryButton.hidden = false;
            } finally {
                if (activeRequest === controller) activeRequest = null;
            }
        }

        parentSelect.addEventListener('change', function () {
            positionSelect.dataset.selectedValue = '';
            loadPositions(false);
        });
        retryButton.addEventListener('click', function () {
            loadPositions(false);
        });

        loadPositions(true);
    });
});
</script>

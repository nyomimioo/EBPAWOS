@php
    $step = $step ?? null;
    $selectedRouteId = old(
        'approval_route_id',
        ($selectedRoute ?? null)?->id
            ?? $step?->approval_route_id
            ?? $routes->firstWhere('is_default', true)?->id
    );
    $selectedResponsibilityId = old(
        'officer_responsibility_id',
        $step ? ($step->officer_responsibility_id ?? 'LEGACY') : ''
    );
@endphp

<div>
    <label for="approval_route_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Approval Route <span class="text-red-500">*</span>
    </label>
    <select id="approval_route_id" name="approval_route_id" required
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        <option value="">Select route</option>
        @foreach($routes as $route)
            <option value="{{ $route->id }}" @selected((string) $selectedRouteId === (string) $route->id)>
                {{ $route->route_name }}{{ $route->is_default ? ' (Default)' : '' }}
            </option>
        @endforeach
    </select>
    @error('approval_route_id')
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="step_name" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Step Name <span class="text-red-500">*</span>
    </label>
    <input type="text" id="step_name" name="step_name"
        value="{{ old('step_name', $step?->step_name ?? '') }}"
        maxlength="255" required placeholder="e.g. Department Manager Approval"
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
    @error('step_name')
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="assignee_type" class="mb-1.5 block text-sm font-semibold text-slate-700">
        Assignee Type <span class="text-red-500">*</span>
    </label>
    <select id="assignee_type" name="assignee_type" required
        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
        <option value="">Select assignee type</option>
        <option value="ROLE" @selected(old('assignee_type', $step?->assignee_type ?? '') === 'ROLE')>Role</option>
        <option value="USER" @selected(old('assignee_type', $step?->assignee_type ?? '') === 'USER')>Specific User</option>
    </select>
    @error('assignee_type')
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

{{-- ROLE ASSIGNMENT --}}
<div id="role-field" hidden class="space-y-5">
    <div>
        <label for="assigned_role_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Assigned Role <span class="text-red-500">*</span>
        </label>
        <select id="assigned_role_id" name="assigned_role_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select role</option>
            @foreach($roles as $role)
                <option value="{{ $role->id }}" data-role-name="{{ $role->role_name }}"
                    @selected((string) old('assigned_role_id', $step?->assigned_role_id ?? '') === (string) $role->id)>
                    {{ $role->role_name }}
                </option>
            @endforeach
        </select>
        @error('assigned_role_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div id="officer-responsibility-field" hidden>
        <label for="officer_responsibility_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Officer Responsibility / Assignment Mode <span class="text-red-500">*</span>
        </label>
        <select id="officer_responsibility_id" name="officer_responsibility_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select assignment mode</option>
            <option value="LEGACY" data-legacy="true" @selected((string) $selectedResponsibilityId === 'LEGACY')>
                Retain legacy Officer assignment
            </option>
            @foreach($responsibilities as $responsibility)
                <option value="{{ $responsibility->id }}"
                    data-role-id="{{ $responsibility->officer_role_id }}"
                    @selected((string) $selectedResponsibilityId === (string) $responsibility->id)>
                    {{ $responsibility->name }}
                </option>
            @endforeach
        </select>
        @error('officer_responsibility_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
        <p class="mt-1.5 text-xs text-slate-500">
            Select a responsibility limited to this workflow's Request Type, or explicitly retain the legacy assignment.
        </p>
    </div>

    <p id="requester-department-message" hidden class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">
        The system automatically assigns this step to the requester's department manager. An active Primary Manager is preferred; an eligible Acting Manager is used as fallback. Backup Managers are excluded.
    </p>

    <div id="role-preview-department-field">
        <label for="preview_department_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Preview Department <span class="text-red-500">*</span>
        </label>
        <select id="preview_department_id" name="preview_department_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select department</option>
        </select>
        @error('preview_department_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
        <p class="mt-1.5 text-xs text-slate-500">
            This department is only used to preview eligible employees. Actual assignment is resolved using the request department.
        </p>
    </div>

    <div id="role-preview-card" class="rounded-lg border border-slate-200 bg-slate-50 p-4">
        <h3 class="text-sm font-semibold text-[#142D4E]">Eligible Employee Preview</h3>
        <p class="mt-1 text-xs text-slate-500">
            These employees are displayed for reference only. The actual assignee will be resolved when a request starts.
        </p>
        <div id="role-employee-preview" class="mt-3 space-y-2">
            <p class="text-sm text-slate-500">Select a role and department to view eligible employees.</p>
        </div>
    </div>
</div>

{{-- SPECIFIC USER ASSIGNMENT --}}
<div id="user-field" hidden class="space-y-5">
    <div>
        <label for="filter_role_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Employee Role <span class="text-red-500">*</span>
        </label>
        <select id="filter_role_id" name="filter_role_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select role</option>
            @foreach($roles as $role)
                <option value="{{ $role->id }}"
                    @selected((string) old('filter_role_id', $step?->eligibility_role_id ?? '') === (string) $role->id)>
                    {{ $role->role_name }}
                </option>
            @endforeach
        </select>
        @error('filter_role_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="filter_department_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Department <span class="text-red-500">*</span>
        </label>
        <select id="filter_department_id" name="filter_department_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select department</option>
        </select>
        @error('filter_department_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="assigned_user_id" class="mb-1.5 block text-sm font-semibold text-slate-700">
            Assigned Employee <span class="text-red-500">*</span>
        </label>
        <select id="assigned_user_id" name="assigned_user_id" disabled
            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none transition focus:border-[#285CA3] focus:ring-2 focus:ring-blue-100">
            <option value="">Select employee</option>
        </select>
        @error('assigned_user_id')
            <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
        @enderror
        <p class="mt-1.5 text-xs text-slate-500">
            Role and department are filters only. The selected employee is saved as the specific assignee.
        </p>
    </div>
</div>

<div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">
    <a href="{{ route('workflows.versions.steps.index', [$workflow, $version]) }}"
        class="rounded-lg border border-slate-300 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
        Cancel
    </a>
    <button type="submit"
        class="rounded-lg bg-[#142D4E] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#285CA3]">
        {{ $submitLabel }}
    </button>
</div>

<script id="workflow-step-script" data-departments-url="{{ route('workflows.versions.steps.assignee-departments', ['workflow' => $workflow->id, 'version' => $version->id]) }}" data-employees-url="{{ route('workflows.versions.steps.assignee-employees', ['workflow' => $workflow->id, 'version' => $version->id]) }}" data-old-preview-department="{{ old('preview_department_id', '') }}" data-old-filter-department="{{ old('filter_department_id', $step?->eligibility_department_id ?? '') }}" data-old-assigned-user="{{ old('assigned_user_id', $step?->assigned_user_id ?? '') }}">
    (() => {
        const typeSelect = document.getElementById('assignee_type');

        const roleField = document.getElementById('role-field');
        const userField = document.getElementById('user-field');

        const assignedRoleSelect = document.getElementById('assigned_role_id');
        const officerResponsibilityField = document.getElementById('officer-responsibility-field');
        const officerResponsibilitySelect = document.getElementById('officer_responsibility_id');
        const previewDepartmentSelect = document.getElementById('preview_department_id');
        const previewDepartmentField = document.getElementById('role-preview-department-field');
        const previewCard = document.getElementById('role-preview-card');
        const requesterDepartmentMessage = document.getElementById('requester-department-message');
        const rolePreview = document.getElementById('role-employee-preview');

        const filterRoleSelect = document.getElementById('filter_role_id');
        const filterDepartmentSelect = document.getElementById('filter_department_id');
        const assignedUserSelect = document.getElementById('assigned_user_id');

        const config = document.getElementById('workflow-step-script').dataset;
        const departmentsUrl = config.departmentsUrl;
        const employeesUrl = config.employeesUrl;

        const oldPreviewDepartment = config.oldPreviewDepartment;
        const oldFilterDepartment = config.oldFilterDepartment;
        const oldAssignedUser = document.getElementById('workflow-step-script').dataset.oldAssignedUser;

        async function fetchJson(url, parameters) {
            const query = new URLSearchParams(parameters);
            const response = await fetch(`${url}?${query.toString()}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error('Unable to load assignment options.');
            }

            return response.json();
        }

        function resetSelect(select, placeholder) {
            select.innerHTML = '';
            const option = document.createElement('option');
            option.value = '';
            option.textContent = placeholder;
            select.appendChild(option);
        }

        function addOptions(select, items, selectedValue = '') {
            items.forEach(item => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.department_name;
                option.selected = String(item.id) === String(selectedValue);
                select.appendChild(option);
            });
        }

        function showLoading(container, message) {
            container.innerHTML = '';
            const paragraph = document.createElement('p');
            paragraph.className = 'text-sm text-slate-500';
            paragraph.textContent = message;
            container.appendChild(paragraph);
        }

        function showEmployeesPreview(employees) {
            rolePreview.innerHTML = '';

            if (employees.length === 0) {
                showLoading(rolePreview, 'No eligible employees found for this role and department.');
                return;
            }

            employees.forEach(employee => {
                const item = document.createElement('div');
                item.className = 'rounded-lg border border-slate-200 bg-white p-3';

                const number = document.createElement('p');
                number.className = 'text-xs font-semibold text-[#285CA3]';
                number.textContent = employee.employee_number || 'No Employee Number';

                const name = document.createElement('p');
                name.className = 'mt-1 text-sm font-semibold text-slate-800';
                name.textContent = employee.name;

                const email = document.createElement('p');
                email.className = 'mt-1 text-xs text-slate-500';
                email.textContent = employee.company_email || 'No Company Email';

                item.append(number, name, email);
                rolePreview.appendChild(item);
            });
        }

        async function loadRoleDepartments(roleId, selectedDepartment = '') {
            resetSelect(previewDepartmentSelect, 'Select department');
            previewDepartmentSelect.disabled = true;
            showLoading(rolePreview, 'Loading eligible departments...');

            if (!roleId) {
                showLoading(rolePreview, 'Select a role to view eligible departments.');
                return;
            }

            try {
                const departments = await fetchJson(departmentsUrl, {
                    role_id: roleId
                });

                addOptions(previewDepartmentSelect, departments, selectedDepartment);
                previewDepartmentSelect.disabled = false;

                if (selectedDepartment && departments.some(item => String(item.id) === String(selectedDepartment))) {
                    await loadRolePreview(roleId, selectedDepartment);
                } else {
                    showLoading(rolePreview, departments.length
                        ? 'Select a department to view eligible employees.'
                        : 'No active department has eligible employees for this role.');
                }
            } catch (error) {
                showLoading(rolePreview, error.message);
            }
        }

        async function loadRolePreview(roleId, departmentId) {
            if (!roleId || !departmentId) {
                showLoading(rolePreview, 'Select a role and department to view eligible employees.');
                return;
            }

            showLoading(rolePreview, 'Loading eligible employees...');

            try {
                const employees = await fetchJson(employeesUrl, {
                    role_id: roleId,
                    department_id: departmentId
                });

                showEmployeesPreview(employees);
            } catch (error) {
                showLoading(rolePreview, error.message);
            }
        }

        async function loadUserDepartments(roleId, selectedDepartment = '') {
            resetSelect(filterDepartmentSelect, 'Select department');
            resetSelect(assignedUserSelect, 'Select employee');
            filterDepartmentSelect.disabled = true;
            assignedUserSelect.disabled = true;

            if (!roleId) {
                return;
            }

            try {
                const departments = await fetchJson(departmentsUrl, {
                    role_id: roleId
                });

                addOptions(filterDepartmentSelect, departments, selectedDepartment);
                filterDepartmentSelect.disabled = false;

                if (selectedDepartment && departments.some(item => String(item.id) === String(selectedDepartment))) {
                    await loadUserEmployees(roleId, selectedDepartment, oldAssignedUser);
                }
            } catch (error) {
                resetSelect(filterDepartmentSelect, 'Unable to load departments');
            }
        }

        async function loadUserEmployees(roleId, departmentId, selectedUser = '') {
            resetSelect(assignedUserSelect, 'Select employee');
            assignedUserSelect.disabled = true;

            if (!roleId || !departmentId) {
                return;
            }

            try {
                const employees = await fetchJson(employeesUrl, {
                    role_id: roleId,
                    department_id: departmentId
                });

                employees.forEach(employee => {
                    const option = document.createElement('option');
                    option.value = employee.id;
                    option.textContent = `${employee.employee_number || 'No Number'} - ${employee.name} (${employee.company_email || 'No Email'})`;
                    option.selected = String(employee.id) === String(selectedUser);
                    assignedUserSelect.appendChild(option);
                });

                assignedUserSelect.disabled = employees.length === 0;
            } catch (error) {
                resetSelect(assignedUserSelect, 'Unable to load employees');
            }
        }

        function updateAssigneeFields() {
            const type = typeSelect.value;

            const isRole = type === 'ROLE';
            const isUser = type === 'USER';

            roleField.hidden = !isRole;
            userField.hidden = !isUser;

            assignedRoleSelect.disabled = !isRole;
            updateOfficerResponsibilityField();
            previewDepartmentSelect.disabled = !isRole || !assignedRoleSelect.value;

            filterRoleSelect.disabled = !isUser;
            filterDepartmentSelect.disabled = !isUser || !filterRoleSelect.value;
            assignedUserSelect.disabled = !isUser || !filterDepartmentSelect.value;
        }

        function updateOfficerResponsibilityField() {
            const selectedOption = assignedRoleSelect.options[assignedRoleSelect.selectedIndex];
            const roleName = selectedOption ? selectedOption.dataset.roleName : '';
            const isOfficerRole = typeSelect.value === 'ROLE'
                && ['HR Officer', 'Finance Officer', 'IT Officer'].includes(roleName);

            officerResponsibilityField.hidden = !isOfficerRole;
            officerResponsibilitySelect.disabled = !isOfficerRole;
                officerResponsibilitySelect.required = isOfficerRole;

            Array.from(officerResponsibilitySelect.options).forEach(option => {
                    if (!option.value || option.dataset.legacy === 'true') {
                    option.hidden = false;
                    return;
                }

                option.hidden = option.dataset.roleId !== assignedRoleSelect.value;
            });

            const selectedResponsibility = officerResponsibilitySelect.options[
                officerResponsibilitySelect.selectedIndex
            ];
            if (
                !isOfficerRole
                || (
                    selectedResponsibility
                    && selectedResponsibility.dataset.legacy !== 'true'
                    && selectedResponsibility.dataset.roleId !== assignedRoleSelect.value
                )
            ) {
                officerResponsibilitySelect.value = '';
            }
        }

        function updateDepartmentManagerRoleUi() {
            const selectedOption = assignedRoleSelect.options[assignedRoleSelect.selectedIndex];
            const isDepartmentManager = typeSelect.value === 'ROLE'
                && selectedOption
                && selectedOption.dataset.roleName === 'Department Manager';

            previewDepartmentField.hidden = isDepartmentManager;
            previewCard.hidden = isDepartmentManager;
            requesterDepartmentMessage.hidden = !isDepartmentManager;
            previewDepartmentSelect.disabled = isDepartmentManager || !assignedRoleSelect.value;

            if (isDepartmentManager) {
                previewDepartmentSelect.value = '';
                return;
            }

            if (typeSelect.value === 'ROLE' && assignedRoleSelect.value) {
                previewDepartmentSelect.disabled = false;
            }
        }

        typeSelect.addEventListener('change', function () {
            updateAssigneeFields();
            updateDepartmentManagerRoleUi();
        });

        assignedRoleSelect.addEventListener('change', function () {
            updateOfficerResponsibilityField();
            updateDepartmentManagerRoleUi();
            if (!previewDepartmentField.hidden) {
                loadRoleDepartments(this.value);
            }
        });

        previewDepartmentSelect.addEventListener('change', function () {
            loadRolePreview(assignedRoleSelect.value, this.value);
        });

        filterRoleSelect.addEventListener('change', function () {
            loadUserDepartments(this.value);
        });

        filterDepartmentSelect.addEventListener('change', function () {
            loadUserEmployees(
                filterRoleSelect.value,
                this.value
            );
        });

        updateAssigneeFields();
        updateDepartmentManagerRoleUi();

        if (typeSelect.value === 'ROLE' && assignedRoleSelect.value) {
            updateDepartmentManagerRoleUi();
            if (!previewDepartmentField.hidden) {
                loadRoleDepartments(
                    assignedRoleSelect.value,
                    oldPreviewDepartment
                );
            }
        }

        if (typeSelect.value === 'USER' && filterRoleSelect.value) {
            loadUserDepartments(
                filterRoleSelect.value,
                oldFilterDepartment
            );
        }
    })();
</script>
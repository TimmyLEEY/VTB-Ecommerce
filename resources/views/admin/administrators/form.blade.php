
@extends('admin.layout')

@php
    $editing = isset($administrator);
    $selected = old(
        'permissions',
        $editing ? ($administrator->admin_permissions ?? []) : []
    );
@endphp

@section('title', $editing ? 'Edit Administrator' : 'Invite Administrator')
@section('breadcrumb', 'Administrators & Permissions')

@section('content')

<section class="va-page-heading">

    <a href="{{ route('admin.administrators.index') }}"
       class="va-team-back">
        ← Back to administrators
    </a>

    <span class="va-eyebrow">WORKSPACE MANAGEMENT</span>

    <h1>{{ $editing ? 'Edit administrator.' : 'Invite administrator.' }}</h1>

    <p>Manage identity, role and individual workspace permissions.</p>

</section>

<form method="POST"
      action="{{ $editing
          ? route('admin.administrators.update', $administrator->id)
          : route('admin.administrators.store') }}">

    @csrf

    @if($editing)
        @method('PUT')
    @endif

    <section class="va-panel va-team-panel">

        <div class="va-panel-heading">
            <div>
                <h2>Administrator details</h2>
                <p>Personal information and account access level.</p>
            </div>
        </div>

        <div class="va-team-form-grid">

            <div class="va-form-field">
                <label for="name">Full name</label>
                <input type="text"
                       name="name"
                       id="name"
                       value="{{ old('name', $administrator->name ?? '') }}"
                       maxlength="255"
                       required>
                @error('name')
                    <small class="va-field-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="va-form-field">
                <label for="email">Email address</label>

                @if($editing)

                    <input type="email"
                           id="email"
                           value="{{ $administrator->email }}"
                           readonly>

                @else

                    <input type="email"
                           name="email"
                           id="email"
                           value="{{ old('email') }}"
                           required>

                @endif

                @error('email')
                    <small class="va-field-error">{{ $message }}</small>
                @enderror

            </div>

        </div>

        <div class="va-form-field">

            <label for="admin_role">Administrator role</label>

            <select name="admin_role" id="admin_role" required>

                <option value="admin"
                    @selected(old('admin_role', $administrator->admin_role ?? 'staff') === 'admin')>
                    Administrator
                </option>

                <option value="staff"
                    @selected(old('admin_role', $administrator->admin_role ?? 'staff') === 'staff')>
                    Staff
                </option>

            </select>

            <small class="va-muted">
                Access is determined by the permissions selected below.
            </small>

        </div>

    </section>

    <section class="va-panel va-team-panel">

        <div class="va-panel-heading">

            <div>
                <h2>Module permissions</h2>
                <p>Select only the access this team member requires.</p>
            </div>

            <button type="button"
                    class="va-team-small-button"
                    id="va-select-permissions">
                Select all
            </button>

        </div>

        <div class="va-permission-grid">

            @foreach($permissions as $key => $label)

                <label class="va-permission-item">

                    <input type="checkbox"
                           name="permissions[]"
                           value="{{ $key }}"
                           @checked(in_array($key, (array) $selected, true))>

                    <span>
                        <strong>{{ $label }}</strong>
                        <small>{{ $key }}</small>
                    </span>

                </label>

            @endforeach

        </div>

        @error('permissions')
            <small class="va-field-error">{{ $message }}</small>
        @enderror

    </section>

    <section class="va-panel va-team-panel">

        <div class="va-panel-heading">
            <div>
                <h2>Owner authorization</h2>
                <p>Confirm your identity before saving these changes.</p>
            </div>
        </div>

        <div class="va-form-field">

            <label for="current_password">Your current password</label>

            <input type="password"
                   name="current_password"
                   id="current_password"
                   autocomplete="current-password"
                   maxlength="72"
                   required>

            @error('current_password')
                <small class="va-field-error">{{ $message }}</small>
            @enderror

        </div>

        <p class="va-muted">

            {{ $editing
                ? 'Saving changes will invalidate the administrator’s existing sessions.'
                : 'A secure invitation will be emailed to the recipient. They will create their own password.' }}

        </p>

        <button type="submit" class="va-team-button">

            <i data-lucide="{{ $editing ? 'save' : 'mail' }}"></i>

            {{ $editing ? 'Save changes' : 'Send secure invitation' }}

        </button>

    </section>

</form>

@endsection

@push('scripts')

<script>

    const selectPermissions = document.getElementById(
        'va-select-permissions'
    );

    const permissionBoxes = Array.from(
        document.querySelectorAll('input[name="permissions[]"]')
    );

    function updatePermissionButton() {

        selectPermissions.textContent =
            permissionBoxes.every(input => input.checked)
                ? 'Clear all'
                : 'Select all';

    }

    selectPermissions.addEventListener('click', () => {

        const checked = !permissionBoxes.every(input => input.checked);

        permissionBoxes.forEach(input => input.checked = checked);

        updatePermissionButton();

    });

    permissionBoxes.forEach(input => {

        input.addEventListener('change', updatePermissionButton);

    });

    updatePermissionButton();

</script>

@endpush

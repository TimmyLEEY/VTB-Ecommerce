@extends('account.layout')

@section('title', 'Delivery Addresses')

@section('content')

    @php
        $editingId = old('_address_id');

        $editingAddress = is_scalar($editingId)
            ? $addresses->first(
                fn ($address) =>
                    (string) $address->id === (string) $editingId
            )
            : null;

        $reopenForm = $errors->any()
            && old('_address_form') === '1'
            && (!$editingId || $editingAddress);

        $canAdd = $addresses->count() < $maximumAddresses;

        $addressFields = [
            'label' => [
                'label' => 'Address label',
                'placeholder' => 'Home, Office...',
                'required' => true,
                'max' => 50,
                'autocomplete' => 'off',
            ],
            'recipient_name' => [
                'label' => 'Recipient name',
                'placeholder' => 'Full name',
                'required' => true,
                'max' => 100,
                'autocomplete' => 'name',
            ],
            'phone' => [
                'label' => 'Delivery phone number',
                'placeholder' => '+2348012345678',
                'required' => true,
                'max' => 16,
                'autocomplete' => 'tel',
                'type' => 'tel',
            ],
            'state' => [
                'label' => 'State / Region',
                'placeholder' => 'Enter state or region',
                'required' => false,
                'max' => 100,
                'autocomplete' => 'address-level1',
            ],
            'city' => [
                'label' => 'City / Town',
                'placeholder' => 'Enter city',
                'required' => true,
                'max' => 100,
                'autocomplete' => 'address-level2',
            ],
            'address_line_1' => [
                'label' => 'Street address',
                'placeholder' => 'House number and street name',
                'required' => true,
                'max' => 255,
                'autocomplete' => 'address-line1',
                'wide' => true,
            ],
            'address_line_2' => [
                'label' => 'Apartment / Additional details',
                'placeholder' => 'Apartment, floor, building...',
                'required' => false,
                'max' => 255,
                'autocomplete' => 'address-line2',
                'wide' => true,
            ],
            'postal_code' => [
                'label' => 'Postal code',
                'placeholder' => 'Postal code',
                'required' => false,
                'max' => 20,
                'autocomplete' => 'postal-code',
            ],
            'landmark' => [
                'label' => 'Nearby landmark',
                'placeholder' => 'Help us locate your address',
                'required' => false,
                'max' => 255,
                'autocomplete' => 'off',
            ],
        ];
    @endphp


    <div id="vtb-address-module"
         class="vtb-address-module"
         data-store-url="{{ route('account.addresses.store') }}"
         data-default-country="{{ config('shipping.default_country', 'NG') }}"
         data-reopen="{{ $reopenForm ? 'true' : 'false' }}">


        <!-- ADDRESS PAGE HEADER -->

        <section class="vtb-address-header">

            <div class="vtb-address-header-content">

                <a href="{{ route('account.index') }}"
                   class="vtb-address-back">

                    ← Back to overview

                </a>

                <span class="vtb-account-eyebrow">

                    YOUR WORLD. YOUR DESTINATION.

                </span>

                <h2>Delivery addresses.</h2>

                <p>
                    Wherever life takes you,
                    your VTB pieces can follow.
                    Manage your saved delivery destinations.
                </p>

                <span class="vtb-address-header-count">

                    {{ $addresses->count() }}
                    /
                    {{ $maximumAddresses }}
                    SAVED ADDRESSES

                </span>

            </div>

            <span class="vtb-address-watermark"
                  aria-hidden="true">

                VTB

            </span>

        </section>


        <!-- ADDRESS TOOLBAR -->

        <div class="vtb-address-toolbar">

            <div>

                <h3>Your destinations.</h3>

                <p>
                    Select a preferred address
                    for your future orders.
                </p>

            </div>

            @if($canAdd)

                <button type="button"
                        class="vtb-address-primary"
                        data-address-add>

                    <svg width="20"
                         height="20"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         aria-hidden="true">

                        <path d="M12 5v14M5 12h14"/>

                    </svg>

                    Add new address

                </button>

            @endif

        </div>


        <!-- SAVED ADDRESS CARDS -->

        <div class="vtb-address-grid">

            @foreach($addresses as $address)

                <article class="vtb-address-card
                    {{ $address->is_default ? 'is-default' : '' }}"
                    style="--address-delay: {{ min($loop->index, 6) * 70 }}ms">

                    <div class="vtb-address-card-top">

                        <div class="vtb-address-card-icon">

                            @if(strtolower($address->label) === 'home')

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.4"
                                     aria-hidden="true">

                                    <path d="m3 10 9-7 9 7v11H3z"/>

                                    <path d="M9 21v-8h6v8"/>

                                </svg>

                            @elseif(in_array(
                                strtolower($address->label),
                                ['office', 'work']
                            ))

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.4"
                                     aria-hidden="true">

                                    <rect x="3" y="7"
                                          width="18" height="14"
                                          rx="2"/>

                                    <path d="M8 7V3h8v4M3 13h18"/>

                                </svg>

                            @else

                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.4"
                                     aria-hidden="true">

                                    <path d="M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0Z"/>

                                    <circle cx="12" cy="10" r="3"/>

                                </svg>

                            @endif

                        </div>

                        <div class="vtb-address-card-label">

                            <span>DELIVERY DESTINATION</span>

                            <h3>{{ $address->label }}</h3>

                        </div>

                    </div>


                    @if($address->is_default)

                        <div class="vtb-address-default-badge">

                            <svg width="15"
                                 height="15"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.8"
                                 aria-hidden="true">

                                <path d="m5 12 4 4L19 6"/>

                            </svg>

                            Default delivery address

                        </div>

                    @endif


                    <div class="vtb-address-card-details">

                        <strong>

                            {{ $address->recipient_name }}

                        </strong>

                        <address>

                            <span>
                                {{ $address->address_line_1 }}
                            </span>

                            @if($address->address_line_2)

                                <span>
                                    {{ $address->address_line_2 }}
                                </span>

                            @endif

                            <span>

                                {{ implode(', ', array_filter([
                                    $address->city,
                                    $address->state,
                                    $address->postal_code,
                                ])) }}

                            </span>

                            <span>

                                {{ $countries[$address->country_code]
                                    ?? $address->country_code }}

                            </span>

                        </address>

                        @if($address->landmark)

                            <p class="vtb-address-landmark">

                                Landmark:
                                {{ $address->landmark }}

                            </p>

                        @endif

                        <div class="vtb-address-phone">

                            <svg width="17"
                                 height="17"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5"
                                 aria-hidden="true">

                                <path d="M7 3H4a1 1 0 0 0-1 1c0 9 8 17 17 17a1 1 0 0 0 1-1v-3l-5-2-2 2a15 15 0 0 1-7-7l2-2Z"/>

                            </svg>

                            {{ $address->phone }}

                        </div>

                    </div>


                    <!-- DEFAULT ADDRESS ACTION -->

                    @unless($address->is_default)

                        <form action="{{ route(
                            'account.addresses.default',
                            $address
                        ) }}"
                              method="POST"
                              data-account-form
                              data-loading-message="Updating default address...">

                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="vtb-address-set-default">

                                Set as default address

                                <span aria-hidden="true">↗</span>

                            </button>

                        </form>

                    @endunless


                    <!-- EDIT AND DELETE ACTIONS -->

                    <div class="vtb-address-card-actions">

                        <button type="button"
                                class="vtb-address-edit"
                                data-address-edit
                                data-address-id="{{ $address->id }}"
                                data-update-url="{{ route(
                                    'account.addresses.update',
                                    $address
                                ) }}"
                                data-address="{{ json_encode(
                                    $address->only([
                                        'label',
                                        'recipient_name',
                                        'phone',
                                        'country_code',
                                        'state',
                                        'city',
                                        'address_line_1',
                                        'address_line_2',
                                        'postal_code',
                                        'landmark',
                                        'is_default',
                                    ]),
                                    JSON_INVALID_UTF8_SUBSTITUTE
                                ) }}">

                            <svg width="17"
                                 height="17"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5"
                                 aria-hidden="true">

                                <path d="m14 5 5 5M4 20l5-1L21 7l-5-5L4 14z"/>

                            </svg>

                            Edit address

                        </button>


                        <button type="button"
                                class="vtb-address-delete"
                                data-address-delete
                                data-address-label="{{ $address->label }}"
                                data-delete-url="{{ route(
                                    'account.addresses.destroy',
                                    $address
                                ) }}">

                            <svg width="17"
                                 height="17"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5"
                                 aria-hidden="true">

                                <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>

                            </svg>

                            Delete

                        </button>

                    </div>

                </article>

            @endforeach


            <!-- ADD ADDRESS CARD -->

            @if($canAdd && $addresses->isNotEmpty())

                <button type="button"
                        class="vtb-address-add-card"
                        data-address-add>

                    <span class="vtb-address-add-icon">

                        +

                    </span>

                    <strong>Add another destination.</strong>

                    <span>
                        Home, office or somewhere special.
                    </span>

                </button>

            @endif

        </div>


        <!-- EMPTY STATE -->

        @if($addresses->isEmpty())

            <section class="vtb-address-empty">

                <div class="vtb-address-empty-icon">

                    <svg width="55"
                         height="55"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1"
                         aria-hidden="true">

                        <path d="M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0Z"/>

                        <circle cx="12" cy="10" r="3"/>

                    </svg>

                </div>

                <span class="vtb-account-eyebrow">

                    EVERY JOURNEY STARTS SOMEWHERE

                </span>

                <h3>Where should we deliver?</h3>

                <p>

                    Save your first delivery address
                    for a smoother checkout experience.

                </p>

                @if($canAdd)

                    <button type="button"
                            class="vtb-address-primary"
                            data-address-add>

                        Add your first address

                        <span aria-hidden="true">↗</span>

                    </button>

                @endif

            </section>

        @endif


        <!-- ADDRESS INFORMATION -->

        <section class="vtb-address-information">

            <svg width="26"
                 height="26"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.4"
                 aria-hidden="true">

                <path d="M2 5h13v13H2zM15 9h4l3 5v4h-7"/>

                <circle cx="6" cy="19" r="2"/>

                <circle cx="18" cy="19" r="2"/>

            </svg>

            <div>

                <strong>Made for wherever you are.</strong>

                <p>
                    Delivery availability and shipping charges
                    will be confirmed during checkout.
                    Keep your address and contact number accurate.
                </p>

            </div>

        </section>


        <!-- ADD / EDIT ADDRESS DIALOG -->

        <dialog id="vtb-address-dialog"
                class="vtb-address-dialog"
                aria-labelledby="vtb-address-dialog-title">

            <div class="vtb-address-dialog-inner">

                <header class="vtb-address-dialog-header">

                    <div>

                        <span class="vtb-account-eyebrow">

                            YOUR NEXT DESTINATION

                        </span>

                        <h2 id="vtb-address-dialog-title">

                            {{ $editingAddress
                                ? 'Edit address.'
                                : 'Add an address.' }}

                        </h2>

                        <p>
                            Enter your delivery information below.
                        </p>

                    </div>

                    <button type="button"
                            class="vtb-address-close"
                            data-address-close
                            aria-label="Close address form">

                        ×

                    </button>

                </header>


                <form id="vtb-address-form"
                      class="vtb-address-form"
                      method="POST"
                      action="{{ $editingAddress
                          ? route(
                              'account.addresses.update',
                              $editingAddress
                          )
                          : route('account.addresses.store') }}"
                      data-account-form
                      data-loading-message="Saving your delivery address...">

                    @csrf

                    <input type="hidden"
                           name="_address_form"
                           value="1">

                    <input type="hidden"
                           name="_address_id"
                           id="vtb-address-edit-id"
                           value="{{ $editingAddress?->id }}">

                    <input type="hidden"
                           name="_method"
                           id="vtb-address-method"
                           value="PATCH"
                           @disabled(!$editingAddress)>


                    @if($reopenForm)

                        <div class="vtb-address-form-errors"
                             role="alert"
                             data-address-errors>

                            <strong>
                                Please review your information.
                            </strong>

                            <ul>

                                @foreach($errors->all() as $error)

                                    <li>{{ $error }}</li>

                                @endforeach

                            </ul>

                        </div>

                    @endif


                    <div class="vtb-address-form-grid">

                        @foreach($addressFields as $name => $field)

                            @if($name === 'state')

                                <div class="vtb-address-field
                                            vtb-address-field-wide">

                                    <label for="address-country_code">

                                        Country *

                                    </label>

                                    <select id="address-country_code"
                                            name="country_code"
                                            autocomplete="country"
                                            required>

                                        @foreach($countries as $code => $country)

                                            <option value="{{ $code }}"
                                                @selected(
                                                    old(
                                                        'country_code',
                                                        $editingAddress?->country_code
                                                            ?? config('shipping.default_country', 'NG')
                                                    ) === $code
                                                )>

                                                {{ $country }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                            @endif


                            <div class="vtb-address-field
                                {{ !empty($field['wide'])
                                    ? 'vtb-address-field-wide'
                                    : '' }}">

                                <label for="address-{{ $name }}">

                                    {{ $field['label'] }}

                                    @if($field['required'])

                                        <span>*</span>

                                    @endif

                                </label>

                                @php
                                    $fieldValue = old(
                                        $name,
                                        $editingAddress?->{$name}
                                            ?? ''
                                    );
                                @endphp

                                <input type="{{ $field['type'] ?? 'text' }}"
                                       id="address-{{ $name }}"
                                       name="{{ $name }}"
                                       value="{{ is_scalar($fieldValue)
                                           ? $fieldValue
                                           : '' }}"
                                       placeholder="{{ $field['placeholder'] }}"
                                       maxlength="{{ $field['max'] }}"
                                       autocomplete="{{ $field['autocomplete'] }}"
                                       @required($field['required'])
                                       @error($name)
                                           aria-invalid="true"
                                       @enderror>

                                @if($name === 'phone')

                                    <small>
                                        Include your country code.
                                    </small>

                                @endif

                            </div>

                        @endforeach

                    </div>


                    <!-- DEFAULT ADDRESS CHECKBOX -->

                    <label class="vtb-address-checkbox">

                        <input type="checkbox"
                               name="make_default"
                               value="1"
                               id="vtb-address-default-checkbox"
                               @checked(
                                   old(
                                       'make_default',
                                       $editingAddress?->is_default
                                           ?? $addresses->isEmpty()
                                   )
                               )>

                        <span>

                            <strong>
                                Use as my default delivery address
                            </strong>

                            <small>
                                Preferred destination for future orders.
                            </small>

                        </span>

                    </label>


                    <footer class="vtb-address-dialog-actions">

                        <button type="button"
                                class="vtb-address-secondary"
                                data-address-close>

                            Cancel

                        </button>

                        <button type="submit"
                                class="vtb-address-primary">

                            Save address

                            <span aria-hidden="true">↗</span>

                        </button>

                    </footer>

                </form>

            </div>

        </dialog>


        <!-- DELETE CONFIRMATION DIALOG -->

        <dialog id="vtb-address-delete-dialog"
                class="vtb-address-delete-dialog"
                aria-labelledby="vtb-address-delete-title">

            <div class="vtb-address-delete-inner">

                <div class="vtb-address-delete-icon">

                    <svg width="30"
                         height="30"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.4"
                         aria-hidden="true">

                        <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>

                    </svg>

                </div>

                <h2 id="vtb-address-delete-title">

                    Remove address?

                </h2>

                <p>

                    Are you sure you want to remove

                    <strong id="vtb-address-delete-label"></strong>

                    from your saved destinations?

                </p>

                <small>

                    This will not affect previously placed orders
                    once order address snapshots are implemented.

                </small>

                <form id="vtb-address-delete-form"
                      method="POST"
                      data-account-form
                      data-loading-message="Removing delivery address...">

                    @csrf
                    @method('DELETE')

                    <div class="vtb-address-delete-actions">

                        <button type="button"
                                class="vtb-address-secondary"
                                data-delete-cancel
                                autofocus>

                            Keep address

                        </button>

                        <button type="submit"
                                class="vtb-address-danger">

                            Remove address

                        </button>

                    </div>

                </form>

            </div>

        </dialog>


        <noscript>

            <p>
                Please enable JavaScript to add,
                edit or remove saved addresses.
            </p>

        </noscript>

    </div>


    <!-- BRAND CLOSING -->

    <section class="vtb-account-closing">

        <span>VTB</span>

        <h2>Belief knows no boundaries.</h2>

        <p>VICTORY THROUGH BELIEF</p>

    </section>

@endsection
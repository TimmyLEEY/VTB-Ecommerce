<dialog
    id="va-global-loader"
    class="va-global-loader"
    aria-label="Please wait"
    aria-describedby="va-loader-message"
    aria-busy="true"
>
    <div class="va-loader-content">

        <div class="va-loader-brand">

            <img
                src="{{ asset('images/logo.png') }}"
                alt="VTB"
                class="va-loader-logo"
                onerror="this.hidden = true; this.nextElementSibling.hidden = false;"
            >

            <span class="va-loader-fallback" hidden>
                VTB<span>.</span>
            </span>

        </div>

        <div class="va-loader-brand-caption">
            VICTORY THROUGH BELIEF
        </div>

        <div class="va-loader-track" aria-hidden="true">
            <div class="va-loader-progress"></div>
        </div>

        <p
            id="va-loader-message"
            role="status"
            aria-live="polite"
        >
            Please wait...
        </p>

        <small class="va-loader-caption">
            MANAGEMENT SUITE
        </small>

    </div>
</dialog>
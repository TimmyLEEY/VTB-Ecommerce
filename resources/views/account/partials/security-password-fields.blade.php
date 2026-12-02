<div class="vtb-sec-field">

    <label for="security_new_password">

        New password

    </label>

    <div class="vtb-sec-password-input">

        <input type="password"
               name="password"
               id="security_new_password"
               autocomplete="new-password"
               minlength="12"
               maxlength="72"
               data-sec-strength
               required>

        <button type="button"
                data-sec-toggle="security_new_password"
                aria-label="Show new password"
                aria-pressed="false">

            Show

        </button>

    </div>

    <div class="vtb-sec-strength"
         aria-hidden="true">

        <span></span>
        <span></span>
        <span></span>
        <span></span>

    </div>

    <div class="vtb-sec-strength-caption"
         data-sec-strength-label
         aria-live="polite">

        Password strength

    </div>

    <small class="vtb-sec-field-hint">

        Use at least 12 characters, including
        letters and numbers.

    </small>

    @error('password')

        <small class="vtb-sec-error">

            {{ $message }}

        </small>

    @enderror

</div>


<div class="vtb-sec-field">

    <label for="security_password_confirmation">

        Confirm new password

    </label>

    <div class="vtb-sec-password-input">

        <input type="password"
               name="password_confirmation"
               id="security_password_confirmation"
               autocomplete="new-password"
               minlength="12"
               maxlength="72"
               data-sec-confirm-password
               required>

        <button type="button"
                data-sec-toggle="security_password_confirmation"
                aria-label="Show password confirmation"
                aria-pressed="false">

            Show

        </button>

    </div>

    <small class="vtb-sec-match"
           data-sec-match
           aria-live="polite"></small>

</div>
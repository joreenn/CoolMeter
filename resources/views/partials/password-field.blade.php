<label for="auth-{{ $name }}">{{ $label }}</label>
<div class="password-field">
    <input
        id="auth-{{ $name }}"
        name="{{ $name }}"
        type="password"
        autocomplete="{{ $autocomplete }}"
        autocapitalize="none"
        autocorrect="off"
        spellcheck="false"
        @isset($minlength) minlength="{{ $minlength }}" @endisset
        required
    >
    <button
        type="button"
        class="btn btn-white"
        data-password-toggle="{{ $description }}"
        aria-controls="auth-{{ $name }}"
        aria-label="Show {{ $description }}"
        hidden
    >Show</button>
</div>

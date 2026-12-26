<button {{ $attributes->merge(['type' => 'submit', 'class' => 'store-button primary']) }}>
    {{ $slot }}
</button>

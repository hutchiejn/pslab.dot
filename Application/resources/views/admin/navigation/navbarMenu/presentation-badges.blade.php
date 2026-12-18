<span class="dd-nodrag d-none d-md-inline-flex gap-1 ms-2">
    <span class="badge bg-light text-dark border">{{ admin_lang(['auto' => 'Automatic', 'primary' => 'Primary', 'more' => 'More'][$menu->placement ?? 'auto'] ?? 'Automatic') }}</span>
    <span class="badge {{ ($menu->audience ?? 'all') === 'hidden' ? 'bg-secondary' : 'bg-light text-dark border' }}">{{ admin_lang(['all' => 'Everyone', 'guest' => 'Guests', 'user' => 'Signed in', 'hidden' => 'Hidden'][$menu->audience ?? 'all'] ?? 'Hidden') }}</span>
</span>

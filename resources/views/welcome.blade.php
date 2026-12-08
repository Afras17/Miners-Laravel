<x-layouts::auth :title="__('Welcome')">
    <div class="flex flex-col gap-2 text-center">
        <h1 class="text-2xl font-semibold tracking-[-0.02em]">{{ __('Manage your mining machines') }}</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Add your miners and keep their pool settings under your own account.') }}</p>
    </div>

    <div class="flex flex-col gap-3">
        @auth
            <flux:button variant="primary" :href="route('dashboard')" class="w-full">{{ __('Dashboard') }}</flux:button>
        @else
            <flux:button variant="primary" :href="route('login')" class="w-full">{{ __('Log in') }}</flux:button>
            <flux:button variant="filled" :href="route('register')" class="w-full">{{ __('Register') }}</flux:button>
        @endauth
    </div>
</x-layouts::auth>

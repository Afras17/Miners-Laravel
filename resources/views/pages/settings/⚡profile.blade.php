<?php

use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        {{-- Plain HTTP form (not Livewire): AvatarController validates, redraws and stores privately. --}}
        <form method="POST" action="{{ route('avatar.store') }}" enctype="multipart/form-data" class="my-6 w-full space-y-4">
            @csrf

            <flux:heading size="sm">{{ __('Profile picture') }}</flux:heading>

            @if (auth()->user()->avatar_path)
                <img src="{{ route('avatar.show') }}" alt="{{ __('Your profile picture') }}" class="size-20 rounded-full object-cover" />
            @endif

            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required class="block text-sm" />

            @if (session('errors')?->has('avatar'))
                <flux:text class="text-sm !text-red-600">{{ session('errors')->first('avatar') }}</flux:text>
            @endif

            @if (session('status') === 'avatar-updated')
                <flux:text class="text-sm !text-green-600">{{ __('Profile picture updated.') }}</flux:text>
            @endif

            <flux:button type="submit" data-test="upload-avatar-button">{{ __('Upload') }}</flux:button>
        </form>

        <livewire:pages::settings.delete-user-form />
    </x-pages::settings.layout>
</section>

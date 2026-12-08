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
        <form method="POST" action="{{ route('avatar.store') }}" enctype="multipart/form-data" class="mm-card my-6 w-full p-5"
            x-data="{
                preview: null,
                pick(event) {
                    const file = event.target.files[0];
                    if (this.preview) URL.revokeObjectURL(this.preview);
                    this.preview = file ? URL.createObjectURL(file) : null;
                },
            }">
            @csrf

            <flux:heading size="sm">{{ __('Profile picture') }}</flux:heading>
            <flux:text class="text-[13px]">{{ __('JPEG, PNG or WebP, up to 2 MB.') }}</flux:text>

            <div class="mt-4 flex items-center gap-5">
                <div class="relative size-20 shrink-0 overflow-hidden rounded-full border border-line bg-surface-raised ring-4 ring-accent/10">
                    <img x-show="preview" x-cloak :src="preview" alt="{{ __('Selected picture preview') }}" class="size-full object-cover" />
                    @if (auth()->user()->avatar_path)
                        <img x-show="! preview" src="{{ route('avatar.show') }}" alt="{{ __('Your profile picture') }}" class="size-full object-cover" />
                    @else
                        <span x-show="! preview" class="flex size-full items-center justify-center text-lg font-semibold text-zinc-500 dark:text-zinc-400">{{ auth()->user()->initials() }}</span>
                    @endif
                </div>

                <div class="flex min-w-0 flex-1 flex-col gap-2">
                    <label for="avatar-input" class="text-sm font-medium">{{ __('Choose an image') }}</label>
                    <input id="avatar-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required
                        @if (session('errors')?->has('avatar')) aria-invalid="true" aria-describedby="avatar-error" @endif
                        x-on:change="pick($event)"
                        class="block w-full text-[13px] text-zinc-500 file:me-3 file:cursor-pointer file:rounded-md file:border file:border-line file:bg-surface-raised file:px-3 file:py-1.5 file:text-[13px] file:font-medium file:text-zinc-900 hover:file:border-line-strong dark:text-zinc-400 dark:file:text-zinc-100" />
                </div>
            </div>

            @if (session('errors')?->has('avatar'))
                <flux:text id="avatar-error" class="mt-3 text-sm !text-red-600 dark:!text-red-400">{{ session('errors')->first('avatar') }}</flux:text>
            @endif

            @if (session('status') === 'avatar-updated')
                <flux:text class="mt-3 text-sm !text-emerald-600 dark:!text-emerald-400">{{ __('Profile picture updated.') }}</flux:text>
            @endif

            <div class="mt-4 flex justify-end border-t border-line pt-4">
                <flux:button type="submit" icon="arrow-up-tray" data-test="upload-avatar-button">{{ __('Upload') }}</flux:button>
            </div>
        </form>

        <livewire:pages::settings.delete-user-form />
    </x-pages::settings.layout>
</section>

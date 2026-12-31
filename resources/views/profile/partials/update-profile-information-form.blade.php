<section>
    <header>
        <h2 class="text-lg font-medium text-fp-hi">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-fp-mid">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-fp-hi">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-fp-mid hover:text-fp-hi rounded-md focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-fp-accent">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-fp-success">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div>
            <x-input-label for="profile_current_password" :value="__('Current Password')" />
            <x-text-input id="profile_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" aria-describedby="profile_current_password_help" />
            <p id="profile_current_password_help" class="mt-1 text-sm text-fp-mid">
                {{ __('Only a new email address needs your current password. We tell the old address about the change.') }}
            </p>
            <x-input-error class="mt-2" :messages="$errors->get('current_password')" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <auto-hide-flash text-class="text-sm text-fp-mid">{{ __('Saved.') }}</auto-hide-flash>
            @endif
        </div>
    </form>
</section>

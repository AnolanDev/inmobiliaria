<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Panel')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Home') }}
                    </flux:sidebar.item>
                    @can('viewAny', \App\Models\Project::class)
                        <flux:sidebar.item icon="map" :href="route('projects.index')" :current="request()->routeIs('projects.*')" wire:navigate data-test="nav-projects">
                            {{ __('Projects') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('viewAny', \App\Models\Reservation::class)
                        <flux:sidebar.item icon="bookmark" :href="route('reservations.index')" :current="request()->routeIs('reservations.*')" wire:navigate data-test="nav-reservations">
                            {{ __('Reservations') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('viewAny', \App\Models\Lead::class)
                        <flux:sidebar.item icon="calendar-days" :href="route('leads.index')" :current="request()->routeIs('leads.*')" wire:navigate data-test="nav-leads">
                            {{ __('Visit requests') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('viewAny', \App\Models\Advisor::class)
                        <flux:sidebar.item icon="user-group" :href="route('advisors.index')" :current="request()->routeIs('advisors.*')" wire:navigate data-test="nav-advisors">
                            {{ __('Advisors') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @can('viewAny', \App\Models\User::class)
                    <flux:sidebar.group :heading="__('Administration')" class="grid">
                        <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate data-test="nav-users">
                            {{ __('Users') }}
                        </flux:sidebar.item>
                        @can('viewAny', \App\Models\Amenity::class)
                            <flux:sidebar.item icon="sparkles" :href="route('amenities.index')" :current="request()->routeIs('amenities.*')" wire:navigate data-test="nav-amenities">
                                {{ __('Amenities') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('update', \App\Models\SiteSetting::class)
                            <flux:sidebar.item icon="globe-alt" :href="route('site-settings.edit')" :current="request()->routeIs('site-settings.*')" wire:navigate data-test="nav-site-settings">
                                {{ __('Website') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('viewAny', \App\Models\PrivacyPolicy::class)
                            <flux:sidebar.item icon="shield-check" :href="route('privacy-policy.index')" :current="request()->routeIs('privacy-policy.*')" wire:navigate data-test="nav-privacy-policy">
                                {{ __('Privacy policy') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('viewServerStatus')
                            <flux:sidebar.item icon="server" :href="route('server.show')" :current="request()->routeIs('server.*')" wire:navigate data-test="nav-server">
                                {{ __('Server') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>

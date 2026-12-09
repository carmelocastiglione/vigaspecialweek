<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <x-status-banners />

        <div class="min-h-screen">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-violet-200 bg-gradient-to-b from-violet-50 to-violet-100 dark:border-violet-700 dark:bg-gradient-to-b dark:from-violet-950 dark:to-violet-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
                @if ($likesPublished || $studentSchedulePublished || $courseSelectionPublished)
                @role('student')
                <flux:sidebar.group :heading="__('Student Menu')" class="grid">
                    @if ($likesPublished)
                    <flux:sidebar.item icon="book-open" :href="route('student.activities')" :current="request()->routeIs('student.activities*')" wire:navigate>
                        Attività
                    </flux:sidebar.item>
                    @endif
                    @if ($courseSelectionPublished)
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('student.course-selection')" :current="request()->routeIs('student.course-selection')" wire:navigate>
                        Scelta corsi
                    </flux:sidebar.item>
                    @endif
                    @if ($studentSchedulePublished)
                    <flux:sidebar.item icon="calendar-days" :href="route('student.schedule')" :current="request()->routeIs('student.schedule')" wire:navigate>
                        Il mio orario
                    </flux:sidebar.item>
                    @endif
                </flux:sidebar.group>
                @endrole
                @endif
                @role('teacher')
                @if ($likesPublished || $recommendationsPublished || $teacherSchedulePublished)
                <flux:sidebar.group heading="Menu docente" class="grid">
                    @if ($recommendationsPublished)
                    <flux:sidebar.item icon="user-group" :href="route('teacher.classes')" :current="request()->routeIs('teacher.classes*')" wire:navigate>
                        Le mie classi
                    </flux:sidebar.item>
                    @endif
                    @if ($likesPublished)
                    <flux:sidebar.item icon="book-open" :href="route('teacher.activities')" :current="request()->routeIs('teacher.activities*')" wire:navigate>
                        Attività proposte
                    </flux:sidebar.item>
                    @endif
                    @if ($teacherSchedulePublished)
                    <flux:sidebar.item icon="calendar-days" :href="route('teacher.schedule')" :current="request()->routeIs('teacher.schedule')" wire:navigate>
                        Il mio orario
                    </flux:sidebar.item>
                    @endif
                </flux:sidebar.group>
                @endif
                @endrole
                @can('admin.site')
                <flux:sidebar.group heading="Configurazione" expandable :expanded="request()->routeIs('users.*', 'departments.*', 'categories.*', 'subjects.*', 'classrooms.*', 'school-classes.*', 'assignments.*')" class="grid">
                    <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>
                        Utenti
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="building-office-2" :href="route('departments.index')" :current="request()->routeIs('departments.*')" wire:navigate>
                        Dipartimenti
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="tag" :href="route('categories.index')" :current="request()->routeIs('categories.*')" wire:navigate>
                        Categorie
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="book-open" :href="route('subjects.index')" :current="request()->routeIs('subjects.*')" wire:navigate>
                        Materie
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="building-office" :href="route('classrooms.index')" :current="request()->routeIs('classrooms.*')" wire:navigate>
                        Aule
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="user-group" :href="route('school-classes.index')" :current="request()->routeIs('school-classes.*')" wire:navigate>
                        Classi
                    </flux:sidebar.item>
                    @role('admin')
                        @can('assignments.view')
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('assignments.index')" :current="request()->routeIs('assignments.*')" wire:navigate>
                                Assegnazioni
                            </flux:sidebar.item>
                        @endcan
                    @endrole
                </flux:sidebar.group>
                <flux:sidebar.group heading="Attività" expandable :expanded="request()->routeIs('remedial-activities.*', 'enrichment-activities.*', 'admin.schedule')" class="grid">
                    <flux:sidebar.item icon="academic-cap" :href="route('remedial-activities.index')" :current="request()->routeIs('remedial-activities.*')" wire:navigate>
                        Rinforzi
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="sparkles" :href="route('enrichment-activities.index')" :current="request()->routeIs('enrichment-activities.*')" wire:navigate>
                        Potenziamenti
                    </flux:sidebar.item>
                    @role('admin')
                    <flux:sidebar.item icon="calendar-days" :href="route('admin.schedule')" :current="request()->routeIs('admin.schedule')" wire:navigate>
                        Orario
                    </flux:sidebar.item>
                    @endrole
                </flux:sidebar.group>
                @role('admin')
                <flux:sidebar.group heading="Dati utente" expandable :expanded="request()->routeIs('admin.likes', 'admin.recovery-recommendations', 'admin.recovery-recommendations.*', 'admin.activity-assignments')" class="grid">
                    <flux:sidebar.item icon="heart" :href="route('admin.likes')" :current="request()->routeIs('admin.likes')" wire:navigate>
                        Like
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="flag" :href="route('admin.recovery-recommendations')" :current="request()->routeIs('admin.recovery-recommendations', 'admin.recovery-recommendations.*')" wire:navigate>
                        Segnalazioni rinforzo
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="user-group" :href="route('admin.activity-assignments')" :current="request()->routeIs('admin.activity-assignments')" wire:navigate>
                        Assegnazione studenti
                    </flux:sidebar.item>
                </flux:sidebar.group>
                @endrole
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                @can('admin.site')
                @role('admin')
                <flux:sidebar.item icon="arrow-down-tray" :href="route('imports.index')" :current="request()->routeIs('imports.*')" wire:navigate>
                    Importa dati
                </flux:sidebar.item>
                <flux:sidebar.item icon="arrow-up-tray" :href="route('exports.index')" :current="request()->routeIs('exports.*')" wire:navigate>
                    Esporta dati
                </flux:sidebar.item>
                @endrole
                <flux:sidebar.item icon="cog-6-tooth" :href="route('settings.admin.index')" :current="request()->routeIs('settings.*')" wire:navigate>
                    Impostazioni
                </flux:sidebar.item>
                @endcan
                @role('admin')
                <flux:sidebar.item icon="lifebuoy" :href="route('admin.support-requests.index')" :current="request()->routeIs('admin.support-requests.*')" :badge="$openSupportRequestsCount" wire:navigate>
                    Richieste supporto
                </flux:sidebar.item>
                @else
                <flux:sidebar.item icon="lifebuoy" :href="route('support-requests.create')" :current="request()->routeIs('support-requests.*')" wire:navigate>
                    Richieste supporto
                </flux:sidebar.item>
                @endrole
            </flux:sidebar.nav>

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
                        {{-- 
                        <flux:menu.item :href="#" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                        --}}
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
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
        @livewireScripts
    </body>
</html>

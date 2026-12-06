@if (($isMaintenanceMode ?? false) || auth()->user()?->isImpersonating())
    <div
        class="sticky top-0 z-50"
        data-status-banners
        x-data="{
            observer: null,
            container: null,
            init() {
                this.container = this.$el.parentElement;
                this.observer = new ResizeObserver(() => {
                    this.container.style.setProperty('--status-banners-height', `${this.$el.offsetHeight}px`);
                });
                this.observer.observe(this.$el);
            },
            destroy() {
                this.observer.disconnect();
                this.container.style.removeProperty('--status-banners-height');
            }
        }"
    >
        @if ($isMaintenanceMode ?? false)
            <x-maintenance-banner />
        @endif

        @if (auth()->user()?->isImpersonating())
            <x-impersonation-banner />
        @endif
    </div>
@endif

<div
    x-data="{
        visible: false,
        updateVisibility() { this.visible = window.scrollY > 480 },
        scrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            })
        },
    }"
    x-init="updateVisibility(); window.addEventListener('scroll', () => updateVisibility(), { passive: true })"
    class="pointer-events-none fixed right-4 bottom-4 z-40 sm:right-6 sm:bottom-6"
    style="right: max(1rem, env(safe-area-inset-right)); bottom: max(1rem, env(safe-area-inset-bottom));"
>
    <button
        class="pointer-events-auto inline-flex size-11 items-center justify-center rounded-full border border-blue-200 bg-white text-blue-700 shadow-lg shadow-blue-950/10 transition hover:-translate-y-0.5 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 motion-reduce:transition-none"
        type="button"
        aria-label="Terug naar boven"
        title="Terug naar boven"
        x-cloak
        x-show="visible"
        x-transition.opacity
        x-on:click="scrollToTop()"
    >
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m18 15-6-6-6 6" />
        </svg>
    </button>
</div>

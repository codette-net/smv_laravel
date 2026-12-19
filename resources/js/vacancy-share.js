export default function vacancyShare({ url, title }) {
    const destination = new URL(url, window.location.origin);
    for (const [key, value] of Object.entries({ utm_source: 'smv', utm_medium: 'internal_share', utm_campaign: 'vacancy_share' })) {
        destination.searchParams.set(key, value);
    }
    return {
        url: destination.href,
        title,
        status: '',
        manual: false,
        timer: null,
        destroy() { window.clearTimeout(this.timer); },
        async share() {
            this.manual = false;
            const data = { title: this.title, url: this.url };
            if (typeof navigator.share === 'function' && (! navigator.canShare || navigator.canShare(data))) {
                try {
                    await navigator.share(data);
                    this.status = 'Vacature gedeeld';
                    return;
                } catch (error) {
                    if (error.name === 'AbortError') return;
                }
            }
            try {
                await navigator.clipboard.writeText(this.url);
                this.status = 'Link gekopieerd!';
                window.clearTimeout(this.timer);
                this.timer = window.setTimeout(() => { this.status = ''; }, 3000);
            } catch (error) {
                this.status = 'Kopieer de link hieronder.';
                this.manual = true;
                this.$nextTick(() => { this.$refs.manualLink.focus(); this.$refs.manualLink.select(); });
            }
        },
    };
}

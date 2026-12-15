export default function vacancyLiveSearch({ filtersOpen = false, baselineFilters = {} } = {}) {
    return {
        filtersOpen,
        loading: false,
        announcement: '',
        abortController: null,
        requestSequence: 0,
        pendingUrl: null,
        lastSuccessfulUrl: window.location.href,
        popstateHandler: null,
        sortChangeHandler: null,
        form: null,
        baselineFilters,

        init() {
            this.form = this.$root;
            this.popstateHandler = () => {
                const url = new URL(window.location.href);

                this.syncFormFromUrl(url);
                this.$nextTick(() => this.updateResults(url, { updateHistory: false, force: true }));
            };

            this.sortChangeHandler = (event) => {
                const control = event.target;

                if (control instanceof HTMLSelectElement
                    && control.matches('[data-vacancy-sort]')
                    && control.form === this.form) {
                    this.submitSearch();
                }
            };

            window.addEventListener('popstate', this.popstateHandler);
            document.addEventListener('change', this.sortChangeHandler);
        },

        destroy() {
            this.abortController?.abort();
            window.removeEventListener('popstate', this.popstateHandler);
            document.removeEventListener('change', this.sortChangeHandler);
        },

        queueSearch() {
            this.loading = true;
            this.announcement = '';
        },

        submitSearch() {
            return this.updateResults(this.formUrl());
        },

        clearSearch(target) {
            const url = new URL(target, window.location.origin);

            this.abortController?.abort();
            this.pendingUrl = null;
            this.syncFormFromUrl(url);
            this.$nextTick(() => this.updateResults(url, { force: true }));
        },

        formUrl() {
            const url = new URL(this.form.action, window.location.origin);

            for (const [name, value] of new FormData(this.form).entries()) {
                if (typeof value === 'string' && value !== '' && this.baselineFilters[name] !== value) {
                    url.searchParams.append(name, value);
                }
            }

            return url;
        },

        syncFormFromUrl(url) {
            const additionalFilters = [
                'bedrijf',
                'dienstverband',
                'ervaring',
                'functiegebied',
                'opleiding',
                'sector',
                'vergoeding',
                'bedrag_van',
                'bedrag_tot',
                'werklocatie',
            ];

            for (const control of this.form.elements) {
                if (! control.name || control.name === 'meer_filters' || control.type === 'submit') {
                    continue;
                }

                control.value = url.searchParams.get(control.name)
                    ?? this.baselineFilters[control.name]
                    ?? (control.name === 'sort' ? 'aanbevolen' : '');
            }

            const sort = this.form.elements.namedItem('sort');
            if (sort instanceof HTMLSelectElement && sort.selectedIndex < 0) {
                sort.value = 'aanbevolen';
            }

            window.dispatchEvent(new Event('select-dropdown-sync'));

            this.filtersOpen = url.searchParams.has('meer_filters')
                || additionalFilters.some((name) => url.searchParams.has(name))
                || (url.searchParams.has('sort') && url.searchParams.get('sort') !== 'aanbevolen');
        },

        async updateResults(url, { updateHistory = true, force = false } = {}) {
            const targetUrl = new URL(url, window.location.origin);

            if (targetUrl.href === this.pendingUrl || (! force && targetUrl.href === this.lastSuccessfulUrl)) {
                this.loading = false;

                return;
            }

            const results = document.querySelector('[data-vacancy-results]');

            if (! results) {
                window.location.assign(targetUrl.href);

                return;
            }

            this.abortController?.abort();
            this.abortController = new AbortController();
            const sequence = ++this.requestSequence;
            const activeElement = document.activeElement;
            const focusedElement = activeElement instanceof HTMLElement
                && (this.form.contains(activeElement) || activeElement.form === this.form)
                ? activeElement
                : null;
            const focusedControlName = focusedElement?.getAttribute('name');
            const selection = focusedElement instanceof HTMLInputElement
                ? [focusedElement.selectionStart, focusedElement.selectionEnd]
                : null;

            this.pendingUrl = targetUrl.href;
            this.loading = true;
            this.announcement = '';
            results.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(targetUrl, {
                    headers: {
                        Accept: 'text/html',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-SMV-Search-Results': '1',
                    },
                    signal: this.abortController.signal,
                });

                if (! response.ok) {
                    throw new Error(`Search request failed with status ${response.status}`);
                }

                const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
                const replacement = responseDocument.querySelector('[data-vacancy-results]');

                if (! replacement) {
                    throw new Error('Search response did not contain a results region');
                }

                if (sequence !== this.requestSequence) {
                    return;
                }

                const scrollPosition = { left: window.scrollX, top: window.scrollY };
                results.replaceWith(document.importNode(replacement, true));
                this.lastSuccessfulUrl = targetUrl.href;

                if (updateHistory && targetUrl.href !== window.location.href) {
                    window.history.pushState({ vacancySearch: true }, '', targetUrl);
                }

                const count = Number.parseInt(replacement.dataset.resultCount ?? '0', 10);
                this.announcement = count === 1
                    ? '1 vacature gevonden.'
                    : `${count} vacatures gevonden.`;

                this.$nextTick(() => {
                    window.scrollTo({ ...scrollPosition, behavior: 'auto' });

                    const replacementFocus = focusedElement instanceof HTMLElement && document.contains(focusedElement)
                        ? focusedElement
                        : (focusedControlName ? this.form.elements.namedItem(focusedControlName) : null);

                    if (replacementFocus instanceof HTMLElement
                        && document.activeElement !== replacementFocus) {
                        replacementFocus.focus({ preventScroll: true });

                        if (selection && replacementFocus instanceof HTMLInputElement) {
                            replacementFocus.setSelectionRange(selection[0], selection[1]);
                        }
                    }
                });
            } catch (error) {
                if (error.name !== 'AbortError' && sequence === this.requestSequence) {
                    results.removeAttribute('aria-busy');
                    this.announcement = 'De vacatures konden niet worden bijgewerkt. Probeer het opnieuw.';
                }
            } finally {
                if (sequence === this.requestSequence) {
                    this.pendingUrl = null;
                    this.loading = false;
                }
            }
        },
    };
}

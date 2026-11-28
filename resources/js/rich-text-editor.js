export default () => ({
    enhanced: false,
    block: 'p',
    active: {
        bold: false,
        italic: false,
        unorderedList: false,
        orderedList: false,
    },
    savedRange: null,
    selectionListener: null,

    init() {
        this.$refs.editor.innerHTML = this.$refs.input.value;
        this.enhanced = true;
        this.selectionListener = () => {
            const selection = window.getSelection();

            if (selection?.rangeCount && this.$refs.editor.contains(selection.anchorNode)) {
                this.captureSelection();
                this.updateState();
            }
        };
        document.addEventListener('selectionchange', this.selectionListener);
        this.$nextTick(() => this.updateState());
    },

    destroy() {
        document.removeEventListener('selectionchange', this.selectionListener);
    },

    captureSelection() {
        const selection = window.getSelection();

        if (!selection?.rangeCount || !this.$refs.editor.contains(selection.anchorNode)) {
            return;
        }

        this.savedRange = selection.getRangeAt(0).cloneRange();
    },

    restoreSelection() {
        if (!this.savedRange) {
            return;
        }

        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(this.savedRange);
    },

    run(command, value = null) {
        this.restoreSelection();
        this.$refs.editor.focus();
        document.execCommand(command, false, value);
        this.captureSelection();
        this.sync();
        this.updateState();
    },

    format(event) {
        const tag = event.target.value;

        this.run('formatBlock', tag);
    },

    addLink() {
        const url = window.prompt('Naar welke veilige URL moet de link verwijzen?');

        if (!url) {
            return;
        }

        if (!/^(https?:\/\/|mailto:|tel:|\/)/i.test(url.trim())) {
            window.alert('Gebruik een http(s)-, mailto-, tel- of relatieve URL.');

            return;
        }

        this.run('createLink', url.trim());
    },

    sync() {
        this.$refs.input.value = this.$refs.editor.innerHTML;
        this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.updateState();
    },

    updateState() {
        if (!this.enhanced) {
            return;
        }

        this.active.bold = document.queryCommandState('bold');
        this.active.italic = document.queryCommandState('italic');
        this.active.unorderedList = document.queryCommandState('insertUnorderedList');
        this.active.orderedList = document.queryCommandState('insertOrderedList');

        const block = String(document.queryCommandValue('formatBlock')).toLowerCase().replace(/[<>]/g, '');
        this.block = ['h2', 'h3'].includes(block) ? block : 'p';
    },
});

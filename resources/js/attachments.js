// Behind <x-ui.attachments>. Files go up one at a time: PHP limits the size of a whole request, so sending
// them together would refuse three files that are each small enough.
export const attachments = ({ model, maxBytes, maxLabel }) => {
    let listeners = null;

    return {
        uploading: '', // name of the file on its way
        progress: 0,
        problems: [],
        over: false,

        // A file can be dropped anywhere on the form, also on the editor.
        init() {
            const form = this.$root.closest('form');
            listeners = new AbortController();
            const on = (type, handler) => form.addEventListener(type, handler, { capture: true, signal: listeners.signal });
            const hasFiles = (e) => [...(e.dataTransfer?.types ?? [])].includes('Files');

            on('dragover', (e) => { if (hasFiles(e)) { e.preventDefault(); this.over = true; } });
            on('dragleave', (e) => { if (!form.contains(e.relatedTarget)) this.over = false; });
            on('drop', (e) => {
                if (!hasFiles(e)) return;
                e.preventDefault();
                e.stopPropagation();
                this.over = false;
                this.add(e.dataTransfer.files);
            });
            on('submit', (e) => {
                if (!this.uploading) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                this.problems = ['Wait until the upload has finished, then send.'];
            });
        },

        destroy() { listeners?.abort(); },

        async add(list) {
            const files = [...list];
            this.$refs.input.value = ''; // so the same file can be picked again after it was removed
            if (this.uploading) {
                this.problems = ['Wait until the current upload has finished, then add more files.'];
                return;
            }

            this.problems = [];
            for (const file of files) {
                if (file.size > maxBytes) {
                    this.problems.push(`${file.name} is larger than ${maxLabel}.`);
                    continue;
                }
                this.uploading = file.name;
                this.progress = 0;
                await new Promise((done) => this.$wire.uploadMultiple(
                    model,
                    [file],
                    done,
                    () => { this.problems.push(`${file.name} could not be uploaded. Try again.`); done(); },
                    (e) => { this.progress = e.detail.progress; },
                    done,
                ));
            }
            this.uploading = '';
        },
    };
};

import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller<HTMLFormElement> {
    static targets = ['hint', 'frame', 'error', 'message'];
    static values = { error: String };

    declare readonly frameTarget: HTMLIFrameElement;
    declare readonly hintTarget: HTMLElement;
    declare readonly errorTarget: HTMLElement;
    declare readonly messageTarget: HTMLElement;
    declare readonly errorValue: string;

    private request?: AbortController;
    private pdfUrl?: string;

    async preview(event: Event): Promise<void> {
        const button = event.currentTarget as HTMLButtonElement;
        const data = new FormData(this.element);
        data.set('preview', button.value);
        this.request?.abort();
        const { signal } = this.request = new AbortController();
        button.disabled = true;
        button.classList.add('btn-loading');
        this.errorTarget.hidden = true;
        this.frameTarget.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(this.element.action, { method: 'POST', body: data, signal });
            if (response.ok && response.headers.get('content-type') === 'application/pdf') {
                const pdf = await response.blob();
                this.releasePdf();
                this.pdfUrl = URL.createObjectURL(pdf);
                const link = document.createElement('a');
                link.href = this.pdfUrl;
                link.download = 'preview.pdf';
                link.click();
                return;
            }

            const result: { html?: string; error?: string } = await response.json();
            if (!response.ok || typeof result.html !== 'string') {
                this.showError(result.error ?? this.errorValue);
                return;
            }

            this.frameTarget.srcdoc = result.html;
            this.hintTarget.hidden = true;
            this.frameTarget.hidden = false;
        } catch {
            if (!signal.aborted) {
                this.showError(this.errorValue);
            }
        } finally {
            button.disabled = false;
            button.classList.remove('btn-loading');
            if (!signal.aborted) {
                this.frameTarget.removeAttribute('aria-busy');
            }
        }
    }

    private showError(message: string): void {
        this.frameTarget.hidden = true;
        this.hintTarget.hidden = true;
        this.messageTarget.textContent = message;
        this.errorTarget.hidden = false;
    }

    private releasePdf(): void {
        if (this.pdfUrl) {
            URL.revokeObjectURL(this.pdfUrl);
            this.pdfUrl = undefined;
        }
    }

    disconnect(): void {
        this.request?.abort();
        this.releasePdf();
    }
}

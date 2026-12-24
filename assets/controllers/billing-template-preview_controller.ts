import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller<HTMLFormElement> {
    static targets = ['frame', 'error', 'message'];
    static values = { error: String };

    declare readonly frameTarget: HTMLIFrameElement;
    declare readonly errorTarget: HTMLElement;
    declare readonly messageTarget: HTMLElement;
    declare readonly errorValue: string;

    private timer?: number;
    private previewRequest?: AbortController;
    private pdfRequest?: AbortController;
    private pdfUrl?: string;

    connect(): void {
        void this.refresh();
    }

    schedule(): void {
        window.clearTimeout(this.timer);
        this.previewRequest?.abort();
        this.pdfRequest?.abort();
        this.timer = window.setTimeout(() => void this.refresh(), 350);
    }

    private request(format: 'html' | 'pdf', signal: AbortSignal): Promise<Response> {
        const body = new FormData(this.element);
        body.set('preview', format);
        return fetch(this.element.action, { method: 'POST', body, signal });
    }

    private async refresh(): Promise<void> {
        this.previewRequest = new AbortController();
        const { signal } = this.previewRequest;
        this.frameTarget.setAttribute('aria-busy', 'true');

        try {
            const response = await this.request('html', signal);
            const result: { html?: string; error?: string } = await response.json();
            if (signal.aborted) return;
            if (!response.ok || typeof result.html !== 'string') {
                this.showError(result.error ?? this.errorValue);
                return;
            }

            this.errorTarget.hidden = true;
            this.frameTarget.srcdoc = result.html;
        } catch {
            if (!signal.aborted) this.showError(this.errorValue);
        } finally {
            if (!signal.aborted) this.frameTarget.removeAttribute('aria-busy');
        }
    }

    async previewPdf(event: Event): Promise<void> {
        const button = event.currentTarget as HTMLButtonElement;
        this.pdfRequest = new AbortController();
        const { signal } = this.pdfRequest;
        button.disabled = true;
        button.classList.add('btn-loading');

        try {
            const response = await this.request('pdf', signal);
            if (!response.ok || response.headers.get('content-type') !== 'application/pdf') {
                const result: { error?: string } = await response.json();
                if (!signal.aborted) this.showError(result.error ?? this.errorValue);
                return;
            }

            const pdf = await response.blob();
            if (signal.aborted) return;
            this.errorTarget.hidden = true;
            this.releasePdf();
            this.pdfUrl = URL.createObjectURL(pdf);
            const link = document.createElement('a');
            link.href = this.pdfUrl;
            link.download = 'preview.pdf';
            link.click();
        } catch {
            if (!signal.aborted) this.showError(this.errorValue);
        } finally {
            button.disabled = false;
            button.classList.remove('btn-loading');
        }
    }

    private showError(message: string): void {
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
        window.clearTimeout(this.timer);
        this.previewRequest?.abort();
        this.pdfRequest?.abort();
        this.releasePdf();
    }
}

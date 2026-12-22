import { Controller } from '@hotwired/stimulus';
import { basicSetup } from 'codemirror';
import { html } from '@codemirror/lang-html';
import type { Range } from '@codemirror/state';
import { Decoration, EditorView } from '@codemirror/view';

const closers: Record<string, string> = { '{{': '}}', '{%': '%}', '{#': '#}' };

const twig = EditorView.decorations.compute(['doc'], ({ doc }) => {
    const source = doc.toString();
    const pending = new Map<string, number>();
    const ranges: Range<Decoration>[] = [];
    for (let i = 0; i < source.length - 1; i++) {
        const pair = source.slice(i, i + 2);
        const closer = closers[pair];
        if (closer) {
            if (!pending.has(closer)) pending.set(closer, i);
            continue;
        }

        const start = pending.get(pair);
        if (start === undefined || i < start + 2) continue;

        // A completed outer token owns its contents, e.g. a comment containing a field.
        for (const [end, from] of pending) {
            if (from >= start) pending.delete(end);
        }
        while (ranges.length && ranges[ranges.length - 1].from > start) ranges.pop();
        const kind = pair === '#}' ? 'comment' : pair === '%}' ? 'tag' : 'field';
        ranges.push(Decoration.mark({ class: `cm-twig-${kind}` }).range(start, i + 2));
    }
    return Decoration.set(ranges);
});

/* stimulusFetch: 'lazy' */
export default class extends Controller<HTMLTextAreaElement> {
    private view?: EditorView;
    private label?: HTMLLabelElement;
    private required = false;

    connect(): void {
        const textarea = this.element;
        this.label = textarea.labels[0];
        this.required = textarea.required;
        this.view = new EditorView({
            doc: textarea.value,
            extensions: [
                basicSetup, html(), twig, EditorView.lineWrapping,
                EditorView.editorAttributes.of({ class: 'billing-template-editor' }),
                EditorView.contentAttributes.of({
                    'aria-label': this.label?.textContent?.trim() ?? textarea.name,
                    'aria-required': String(this.required),
                    'aria-invalid': String(textarea.classList.contains('is-invalid')),
                    'aria-describedby': textarea.getAttribute('aria-describedby') ?? '',
                }),
                EditorView.updateListener.of(({ docChanged, state }) => {
                    if (docChanged) {
                        textarea.value = state.doc.toString();
                        textarea.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                }),
            ],
        });
        textarea.after(this.view.dom);
        textarea.hidden = true;
        textarea.required = false;
        this.label?.addEventListener('click', this.focus);
    }

    private focus = (): void => this.view?.focus();

    disconnect(): void {
        this.label?.removeEventListener('click', this.focus);
        this.view?.destroy();
        this.view = undefined;
        this.element.hidden = false;
        this.element.required = this.required;
    }
}

import { Controller } from '@hotwired/stimulus';
import { basicSetup } from 'codemirror';
import { html } from '@codemirror/lang-html';
import { RangeSetBuilder } from '@codemirror/state';
import { Decoration, EditorView } from '@codemirror/view';

const twig = EditorView.decorations.compute(['doc'], ({ doc }) => {
    const ranges = new RangeSetBuilder<Decoration>();
    const tokens = /\{\{[\s\S]*?\}\}|\{%[\s\S]*?%\}|\{#[\s\S]*?#\}/g;
    const source = doc.toString();
    let match;
    while ((match = tokens.exec(source)) !== null) {
        const kind = match[0][1] === '#' ? 'comment' : match[0][1] === '%' ? 'tag' : 'field';
        ranges.add(match.index, tokens.lastIndex, Decoration.mark({ class: `cm-twig-${kind}` }));
    }
    return ranges.finish();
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

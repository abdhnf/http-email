import { Editor, Extension } from '@tiptap/core';
import { Plugin } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';
import TextAlign from '@tiptap/extension-text-align';
import Link from '@tiptap/extension-link';
import Image from '@tiptap/extension-image';

// Marks {{ name }} so a variable is easy to tell from text. It stays plain text in the document.
const Variables = Extension.create({
    name: 'variables',
    addProseMirrorPlugins() {
        const find = (doc) => {
            const marks = [];
            doc.descendants((node, pos) => {
                if (!node.isText) return;
                for (const m of node.text.matchAll(/\{\{\s*[\w.]+\s*\}\}/g)) {
                    marks.push(Decoration.inline(pos + m.index, pos + m.index + m[0].length, { class: 'is-variable' }));
                }
            });
            return DecorationSet.create(doc, marks);
        };

        return [new Plugin({
            state: { init: (_, { doc }) => find(doc), apply: (tr, old) => (tr.docChanged ? find(tr.doc) : old) },
            props: { decorations(state) { return this.getState(state); } },
        })];
    },
});

const extensions = (placeholder, variables) => [
    StarterKit.configure({
        heading: { levels: [1, 2, 3] },
        link: false,
    }),
    // Text typed right after a link is not part of it. Mail programs decide themselves how a link opens.
    Link.extend({ inclusive: false }).configure({
        openOnClick: false,
        defaultProtocol: 'https',
        HTMLAttributes: { target: null, rel: null, class: null },
    }),
    TextAlign.configure({ types: ['heading', 'paragraph'] }),
    Image.configure({ inline: true, allowBase64: false }),
    Placeholder.configure({ placeholder }),
    ...(variables ? [Variables] : []),
];

/**
 * The document as email HTML. Mail programs give a <p> inside a list item wide margins, so single ones go,
 * and show an empty <p> as nothing, so a blank line gets a <br>. load() undoes the latter.
 */
export function toHtml(editor) {
    if (editor.isEmpty) return '';
    const box = new DOMParser().parseFromString(editor.getHTML(), 'text/html').body;
    box.querySelectorAll('li > p:first-child').forEach((p) => {
        if (!p.attributes.length && !(p.nextElementSibling?.tagName === 'P')) p.replaceWith(...p.childNodes);
    });
    // Tiptap keeps an empty paragraph after a list or an image to click in; it is not part of the message.
    if (box.childElementCount > 1 && box.lastElementChild.matches('p:empty')) box.lastElementChild.remove();
    box.querySelectorAll('p:empty').forEach((p) => p.append(document.createElement('br')));
    return box.innerHTML;
}

const visualContent = (html) => html.replace(/(<p\b[^>]*>)<br\s*\/?><\/p>/gi, '$1</p>');

/** Shows HTML from outside the editor, without reporting it as a change. */
export const load = (editor, html) => editor.commands.setContent(visualContent(html), { emitUpdate: false });

const ALIAS = { B: 'STRONG', I: 'EM', DEL: 'S', STRIKE: 'S' };
const PLAIN = ['P', 'BR', 'DIV', 'SPAN']; // may be regrouped when they carry no attributes

/** Everything in the markup that has to survive a round trip: tags, attributes and text. */
function inventory(html) {
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    const seen = new Map();
    const add = (key) => seen.set(key, (seen.get(key) ?? 0) + 1);
    body.querySelectorAll('*').forEach((el) => {
        const tag = ALIAS[el.tagName] ?? el.tagName;
        if (!PLAIN.includes(tag)) add(tag);
        for (const { name, value } of el.attributes) {
            const clean = name === 'style' ? value.replace(/\s|;$/g, '') : value;
            // Attributes Tiptap writes itself, with their default values.
            if (clean !== '' && !(tag === 'OL' && name === 'start' && clean === '1')) add(`${tag}[${name}=${clean}]`);
        }
    });
    return { seen, text: body.textContent.replace(/\s+/g, '') };
}

/** True when the visual editor would drop part of this HTML, for example a table layout or inline styles. */
export function losesMarkup(html, roundTrip) {
    if (/<!doctype|<html|<head|<body|<style|<script|<!--/i.test(html)) return true;
    const before = inventory(html);
    const after = inventory(roundTrip);
    if (before.text !== after.text) return true;
    return [...before.seen].some(([key, n]) => (after.seen.get(key) ?? 0) < n);
}

export function createEditor({ element, html, placeholder, variables, attributes, onUpdate, onFocus, onState }) {
    return new Editor({
        element,
        content: visualContent(html),
        extensions: extensions(placeholder, variables),
        editorProps: { attributes: { class: 'ui-prose', role: 'textbox', 'aria-multiline': 'true', ...attributes } },
        onUpdate,
        onFocus,
        onTransaction: onState,
    });
}

/** What the toolbar shows as pressed or available. */
export function toolbarState(editor) {
    const on = (...args) => editor.isActive(...args);
    return {
        block: on('heading', { level: 1 }) ? 'h1' : on('heading', { level: 2 }) ? 'h2' : on('heading', { level: 3 }) ? 'h3' : 'p',
        bold: on('bold'),
        italic: on('italic'),
        underline: on('underline'),
        strike: on('strike'),
        link: on('link'),
        bulletList: on('bulletList'),
        orderedList: on('orderedList'),
        blockquote: on('blockquote'),
        center: on({ textAlign: 'center' }),
        right: on({ textAlign: 'right' }),
        canUndo: editor.can().undo(),
        canRedo: editor.can().redo(),
    };
}

const COMMANDS = {
    p: (c) => c.setParagraph(),
    h1: (c) => c.toggleHeading({ level: 1 }),
    h2: (c) => c.toggleHeading({ level: 2 }),
    h3: (c) => c.toggleHeading({ level: 3 }),
    bold: (c) => c.toggleBold(),
    italic: (c) => c.toggleItalic(),
    underline: (c) => c.toggleUnderline(),
    strike: (c) => c.toggleStrike(),
    bulletList: (c) => c.toggleBulletList(),
    orderedList: (c) => c.toggleOrderedList(),
    blockquote: (c) => c.toggleBlockquote(),
    left: (c) => c.unsetTextAlign(),
    center: (c) => c.setTextAlign('center'),
    right: (c) => c.setTextAlign('right'),
    rule: (c) => c.setHorizontalRule(),
    clear: (c) => c.unsetAllMarks().clearNodes(),
    undo: (c) => c.undo(),
    redo: (c) => c.redo(),
};

export const run = (editor, name) => COMMANDS[name](editor.chain().focus()).run();

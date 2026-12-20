// Выноска -- цитата с жирной меткой в начале. Вид по метке определяет MarkdownRenderer::markCallouts(),
// правила здесь те же.
const KINDS = [
    ['calloutSummary', 'Коротко', ['коротко', 'короткий вывод']],
    ['calloutInfo', 'Важно', ['важно']],
    ['calloutTip', 'Совет', ['совет', 'best practice']],
];
export const CALLOUT_TITLES = Object.fromEntries(KINDS.map(([kind, title]) => [kind, title]));

/** Метка первого абзаца цитаты: вид выноски, позиция и длина слова-метки внутри абзаца. */
export const calloutLabel = (quote) => {
    const paragraph = quote.firstChild;
    if (paragraph?.type.name !== 'paragraph') return null;
    let text = '';
    for (let index = 0; index < paragraph.childCount; index++) {
        const node = paragraph.child(index);
        if (!node.isText || !node.marks.some((mark) => mark.type.name === 'strong')) break;
        text += node.text;
    }
    const lower = text.toLowerCase();
    for (const [kind, , prefixes] of KINDS) {
        const prefix = prefixes.find((item) => lower.startsWith(item));
        // "Важные сроки": вид тот же, но слово -- часть фразы автора, менять его нельзя.
        if (prefix) return {kind, length: /^\p{L}/u.test(lower.slice(prefix.length)) ? 0 : prefix.length};
    }
    return null;
};

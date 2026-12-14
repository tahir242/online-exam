/** Render LaTeX formulas \( … \) and \[ … \] inside rich content. KaTeX is loaded only when needed. */
let katexLoader = null;
window.renderMath = async (root = document) => {
    const nodes = [...root.querySelectorAll('.prose-exam')].filter((n) => /\\\(|\\\[/.test(n.textContent));
    if (root.classList?.contains('prose-exam') && /\\\(|\\\[/.test(root.textContent)) nodes.push(root);
    if (!nodes.length) return;
    katexLoader ??= Promise.all([import('katex/contrib/auto-render'), import('katex/dist/katex.min.css')]);
    const [{ default: renderMathInElement }] = await katexLoader;
    nodes.forEach((n) => renderMathInElement(n, {
        delimiters: [{ left: '\\[', right: '\\]', display: true }, { left: '\\(', right: '\\)', display: false }],
        throwOnError: false,
    }));
};
document.addEventListener('DOMContentLoaded', () => window.renderMath());

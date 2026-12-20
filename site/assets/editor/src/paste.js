// HTML из Word, Google Docs, Excel и почты -> простая разметка, которую понимает схема редактора.
// Разбор идёт в отдельном документе: скрипты не выполняются, картинки не запрашиваются.
const BLOCKS = 'p, div, h1, h2, h3, h4, h5, h6, ul, ol, li, table, blockquote, pre, hr';
const JUNK = 'style, script, meta, link, title, xml, br.Apple-interchange-newline';
const KEPT_ATTRIBUTES = new Set(['href', 'src', 'alt', 'start', 'data-list', 'data-level', 'data-start']);
const KEPT_STYLES = ['font-weight', 'font-style'];

const style = (element) => element.getAttribute('style') ?? '';
const unwrap = (element) => element.replaceWith(...element.childNodes);
const rename = (element, name) => {
    const next = element.ownerDocument.createElement(name);
    next.append(...element.childNodes);
    element.replaceWith(next);
    return next;
};
const isBlank = (node) => node.nodeType === 3 && !node.data.trim();

// <o:p>, <w:sdt>, <v:shape>: служебные теги Office. Текст внутри оставляем.
const dropOfficeNoise = (body) => {
    const comments = body.ownerDocument.createTreeWalker(body, 128);
    const found = [];
    while (comments.nextNode()) found.push(comments.currentNode);
    found.forEach((comment) => comment.remove());
    body.querySelectorAll(JUNK).forEach((element) => element.remove());
    body.querySelectorAll('*').forEach((element) => {
        if (/display:\s*none|mso-hide:\s*all/i.test(style(element))) element.remove();
        else if (element.localName.includes(':')) unwrap(element);
    });
};

// Word размечает список абзацами с mso-list, Word Online -- отдельным <ul> на каждый пункт.
const markLists = (body) => {
    body.querySelectorAll('p').forEach((paragraph) => {
        const word = /mso-list:\s*l\d+\s+level(\d+)/i.exec(style(paragraph));
        const marker = [...paragraph.querySelectorAll('span')].find((span) => /mso-list:\s*Ignore/i.test(style(span)));
        if (word && marker) {
            const text = marker.textContent.trim();
            const ordered = /^\(?([\d.]+|[a-zа-я]{1,5})[.)]$/i.test(text);
            marker.remove();
            paragraph.dataset.list = ordered ? 'ol' : 'ul';
            paragraph.dataset.level = word[1];
            const number = /^\(?(\d+)[.)]$/.exec(text);
            if (number) paragraph.dataset.start = number[1];
            return;
        }
        // Список, набранный символами: "• Пункт".
        const first = body.ownerDocument.createTreeWalker(paragraph, 4).nextNode();
        const bullet = /^\s*[•·▪◦‣]\s+/.exec(first?.data ?? '');
        if (bullet && !paragraph.closest('li, td, th')) {
            first.data = first.data.slice(bullet[0].length);
            paragraph.dataset.list = 'ul';
            paragraph.dataset.level = '1';
        }
    });
    body.querySelectorAll('li[data-aria-level]').forEach((item) => {
        const list = item.parentElement;
        const paragraph = rename(item, 'p');
        paragraph.querySelectorAll('p').forEach(unwrap);
        paragraph.dataset.list = list.localName === 'ol' ? 'ol' : 'ul';
        paragraph.dataset.level = item.dataset.ariaLevel;
        if (item.dataset.ariaPosinset) paragraph.dataset.start = item.dataset.ariaPosinset;
    });
    body.querySelectorAll('ul, ol').forEach((list) => {
        if (list.querySelector(':scope > p[data-list]')) unwrap(list);
    });
};

const buildLists = (body) => {
    body.querySelectorAll('p[data-list]').forEach((first) => {
        if (!first.isConnected || !first.dataset.list) return;
        const items = [first];
        for (let next = first.nextSibling; next; next = next.nextSibling) {
            if (isBlank(next)) continue;
            if (next.nodeType !== 1 || !next.dataset?.list) break;
            items.push(next);
        }
        const place = body.ownerDocument.createComment('');
        first.before(place);
        const stack = [];
        items.forEach((paragraph) => {
            const {list: name, start} = paragraph.dataset;
            const level = Number(paragraph.dataset.level) || 1;
            while (stack.length > 1 && stack.at(-1).level > level) stack.pop();
            const top = stack.at(-1);
            if (!top || top.level < level || top.list.localName !== name) {
                const list = body.ownerDocument.createElement(name);
                if (name === 'ol' && Number(start) > 1) list.setAttribute('start', start);
                if (top && top.level < level) {
                    top.list.lastElementChild.append(list);
                } else {
                    if (top) stack.pop();
                    const parent = stack.at(-1);
                    if (parent) parent.list.lastElementChild.append(list);
                    else place.before(list);
                }
                stack.push({list, level});
            }
            const item = body.ownerDocument.createElement('li');
            stack.at(-1).list.append(item);
            ['data-list', 'data-level', 'data-start'].forEach((name) => paragraph.removeAttribute(name));
            item.append(paragraph);
        });
        place.remove();
    });
};

// На сайте есть H2 и H3. Если разделы документа -- H1, вся структура сдвигается на уровень ниже.
const fixHeadings = (body) => {
    body.querySelectorAll('[role="heading"][aria-level]').forEach((element) => {
        if (element.localName === 'p') rename(element, `h${Math.min(6, Math.max(1, Number(element.getAttribute('aria-level')) || 2))}`);
    });
    body.querySelectorAll('p.MsoTitle').forEach((element) => rename(element, 'h2'));
    const shift = body.querySelectorAll('h1').length > 1 ? 1 : 0;
    body.querySelectorAll('h1, h2, h3, h4, h5, h6').forEach((element) => {
        const level = Math.min(3, Math.max(2, Number(element.localName[1]) + shift));
        const heading = rename(element, `h${level}`);
        // Заголовок и так полужирный: "## **Раздел**" -- лишняя разметка.
        heading.querySelectorAll('b, strong, i, em').forEach(unwrap);
        heading.querySelectorAll('[style]').forEach((child) => child.removeAttribute('style'));
    });
};

// Ячейка Markdown -- одна строка текста, объединения ячеек нет.
const fixTables = (body) => {
    const {ownerDocument} = body;
    // Внутренние таблицы раньше внешних: к разбору внешней их уже заменил текст.
    [...body.querySelectorAll('table')].reverse().forEach((table) => {
        const rows = [...table.rows];
        if (rows.length === 1 && rows[0].cells.length === 1) {
            // Рамка вокруг текста, а не таблица.
            table.replaceWith(...rows[0].cells[0].childNodes);
            return;
        }
        const grid = rows.map(() => []);
        rows.forEach((row, top) => [...row.cells].forEach((cell) => {
            const blocks = cell.querySelectorAll(`${BLOCKS}, td, th`);
            blocks.forEach((block) => block.after(' '));
            blocks.forEach(unwrap);
            cell.querySelectorAll('br, tbody, thead, tfoot, tr').forEach((element) => (element.localName === 'br' ? element.replaceWith(' ') : unwrap(element)));
            let left = 0;
            while (grid[top][left]) left++;
            const height = Math.min(cell.rowSpan || 1, rows.length - top);
            const width = Math.min(cell.colSpan || 1, 50);
            for (let y = 0; y < height; y++) {
                for (let x = 0; x < width; x++) {
                    grid[top + y][left + x] = x === 0 && y === 0 ? cell : ownerDocument.createElement(cell.localName);
                }
            }
        }));
        const columns = Math.max(...grid.map((row) => row.length));
        rows.forEach((row, top) => {
            row.replaceChildren(...Array.from({length: columns}, (_, left) => grid[top][left] ?? ownerDocument.createElement('td')));
        });
        table.querySelectorAll('colgroup, caption').forEach((element) => element.remove());
    });
};

const fixLinks = (body) => body.querySelectorAll('a').forEach((link) => {
    let href = link.getAttribute('href') ?? '';
    // Google Docs ведёт ссылки через свой счётчик переходов.
    const google = /^https?:\/\/www\.google\.[a-z.]+\/url\?/i.test(href) ? new URL(href).searchParams.get('q') : null;
    if (google) href = google;
    // Оглавление, сноски и файлы с диска автора на сайте никуда не ведут.
    if (/^(https?:|mailto:|tel:)/i.test(href)) link.setAttribute('href', href);
    else unwrap(link);
});

const fixText = (body) => {
    const walker = body.ownerDocument.createTreeWalker(body, 4);
    while (walker.nextNode()) {
        const node = walker.currentNode;
        if (node.parentElement.closest('pre')) continue;
        // Одиночный неразрывный пробел оставляем: он нужен в "100 000 ₽".
        node.data = node.data.replace(/[\u200B\uFEFF\u00AD]/g, '').replace(/[\s\u00A0]{2,}/g, ' ');
    }
};

// Почта и мессенджеры отделяют абзацы двумя переносами.
const splitParagraphs = (body) => [body, ...body.querySelectorAll('p, div')].forEach((element) => {
    if (element.querySelector(BLOCKS)) return;
    const groups = [[]];
    let breaks = 0;
    [...element.childNodes].forEach((node) => {
        if (node.localName === 'br') breaks++;
        else if (!isBlank(node)) {
            if (breaks > 1) groups.push([]);
            breaks = 0;
        }
        groups.at(-1).push(node);
    });
    if (groups.length < 2) return;
    const paragraphs = groups.map((nodes) => {
        const paragraph = body.ownerDocument.createElement('p');
        paragraph.append(...nodes);
        return paragraph;
    });
    if (element === body) body.replaceChildren(...paragraphs);
    else element.replaceWith(...paragraphs);
});

const isBlock = (node) => node?.nodeType === 1 && node.matches(BLOCKS);
const neighbour = (node, direction) => {
    let next = node[direction];
    while (next && (isBlank(next) || next.localName === 'br')) next = next[direction];
    return next;
};
const trimEdges = (element) => {
    const texts = [];
    const walker = element.ownerDocument.createTreeWalker(element, 4);
    while (walker.nextNode()) texts.push(walker.currentNode);
    const trim = (nodes, method) => {
        for (const node of nodes) {
            node.data = node.data[method]();
            if (node.data) return;
        }
    };
    trim(texts, 'trimStart');
    trim(texts.reverse(), 'trimEnd');
};
const dropEmpty = (body) => {
    [...body.querySelectorAll('br')].forEach((br) => {
        const [before, after] = [neighbour(br, 'previousSibling'), neighbour(br, 'nextSibling')];
        // Перенос между абзацами и по краям абзаца -- пустая строка, а не часть текста.
        if ((!before || isBlock(before) || !after || isBlock(after)) && (br.parentElement === body || isBlock(br.parentElement))) br.remove();
    });
    body.querySelectorAll('p, h2, h3, div, li').forEach((element) => {
        if (!element.textContent.trim() && !element.querySelector('img, table, hr')) element.remove();
    });
    body.querySelectorAll('p, h2, h3, li, td, th').forEach((element) => {
        if (!element.querySelector(BLOCKS)) trimEdges(element);
    });
    body.querySelectorAll('div').forEach((element) => {
        if ([...element.children].some(isBlock)) unwrap(element);
    });
};

const fixAttributes = (body) => body.querySelectorAll('*').forEach((element) => {
    const kept = KEPT_STYLES.map((name) => [name, element.style?.getPropertyValue(name)]).filter(([, value]) => value);
    [...element.attributes].forEach(({name}) => {
        if (!KEPT_ATTRIBUTES.has(name)) element.removeAttribute(name);
    });
    if (kept.length > 0) element.setAttribute('style', kept.map(([name, value]) => `${name}: ${value}`).join('; '));
});

export const cleanPastedHtml = (html) => {
    // Скопировано в самом редакторе: разметка уже своя.
    if (html.includes('data-pm-slice')) return html;
    const {body} = new window.DOMParser().parseFromString(html, 'text/html');
    dropOfficeNoise(body);
    markLists(body);
    fixHeadings(body);
    fixTables(body);
    fixLinks(body);
    fixText(body);
    body.querySelectorAll('s, strike').forEach((element) => rename(element, 'del'));
    splitParagraphs(body);
    dropEmpty(body);
    buildLists(body);
    fixAttributes(body);
    return body.innerHTML;
};

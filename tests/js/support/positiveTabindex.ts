import { parse } from 'vue/compiler-sfc';

export type PositiveTabindex = {
    line: number;
    value: number;
};

// Values of Vue's NodeTypes enum (@vue/compiler-core), which vue/compiler-sfc
// does not re-export and is not a direct dependency.
const ATTRIBUTE = 6;
const DIRECTIVE = 7;

const NUMERIC_LITERAL = /^\s*[-+]?\d+\s*$/;

type TemplateNode = {
    type: number;
    name?: string;
    value?: { content: string };
    arg?: { content?: string };
    exp?: { content?: string };
    loc: { start: { line: number } };
    props?: TemplateNode[];
    children?: TemplateNode[];
};

/** The literal value of a tabindex prop, or null when it is not a number literal. */
function literalTabindex(prop: TemplateNode): number | null {
    let raw: string | undefined;

    if (prop.type === ATTRIBUTE && prop.name === 'tabindex') {
        raw = prop.value?.content;
    } else if (
        prop.type === DIRECTIVE &&
        prop.name === 'bind' &&
        prop.arg?.content === 'tabindex'
    ) {
        raw = prop.exp?.content;
    }

    return raw !== undefined && NUMERIC_LITERAL.test(raw) ? Number(raw) : null;
}

function collect(node: TemplateNode, found: PositiveTabindex[]): void {
    for (const prop of node.props ?? []) {
        const value = literalTabindex(prop);

        if (value !== null && value > 0) {
            found.push({ line: prop.loc.start.line, value });
        }
    }

    for (const child of node.children ?? []) {
        collect(child, found);
    }
}

/**
 * Positive tabindex values in a .vue template, static (`tabindex="1"`) or
 * bound to a number literal (`:tabindex="1"`, `:tabindex="+1"`). They pull an
 * element ahead of the DOM order and break the natural focus order (WCAG
 * 2.4.3). 0 and -1 are fine.
 *
 * Known limits, not detected:
 * - the camelCase prop (`:tabIndex="1"`);
 * - an object bound with v-bind (`v-bind="{ tabindex: 1 }"`);
 * - a string literal (`:tabindex="'1'"`) or any other non-literal expression;
 * - render functions, and the components/ui folder the guard skips.
 */
export function findPositiveTabindex(
    source: string,
    fileName: string,
): PositiveTabindex[] {
    const { descriptor } = parse(source, { filename: fileName });
    const found: PositiveTabindex[] = [];

    if (descriptor.template?.ast) {
        collect(descriptor.template.ast as unknown as TemplateNode, found);
    }

    return found;
}

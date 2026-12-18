/// <reference types="node" />
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vite-plus/test';
import { findPositiveTabindex } from './support/positiveTabindex';

// Spec 001, R12 (task 7.7): no template sets a positive tabindex, which would
// pull elements ahead of the DOM order and break the focus order (WCAG 2.4.3).
const root = fileURLToPath(new URL('../../resources/js', import.meta.url));

// shadcn-vue vendor code, as in the untranslated-text guard.
const excludedFolders = ['components/ui/'];

const scannedFiles = (
    readdirSync(root, { recursive: true, encoding: 'utf8' }) as string[]
)
    .map((path) => path.replaceAll('\\', '/'))
    .filter((path) => path.endsWith('.vue'))
    .filter((path) => !excludedFolders.some((dir) => path.startsWith(dir)))
    .sort();

const template = (body: string) => `<template>\n${body}\n</template>\n`;

describe('findPositiveTabindex', () => {
    it('finds static and literal-bound positive values', () => {
        const source = template(
            '<div>\n<input tabindex="1" />\n<a :tabindex="5" href="#">x</a>\n<input :tabindex="+2" />\n</div>',
        );

        expect(findPositiveTabindex(source, 'Test.vue')).toEqual([
            { line: 3, value: 1 },
            { line: 4, value: 5 },
            { line: 5, value: 2 },
        ]);
    });

    it('accepts 0, -1 and non-literal expressions', () => {
        const source = template(
            '<div>\n<input tabindex="0" />\n<input :tabindex="-1" />\n<input :tabindex="tabindex" />\n</div>',
        );

        expect(findPositiveTabindex(source, 'Test.vue')).toEqual([]);
    });
});

describe('positive tabindex in resources/js templates', () => {
    it('scans the app templates and skips the vendor folder', () => {
        expect(scannedFiles).toContain('pages/auth/Login.vue');
        expect(
            scannedFiles.filter((path) => path.startsWith('components/ui/')),
        ).toEqual([]);
    });

    it('sets no positive tabindex', () => {
        const problems = scannedFiles.flatMap((path) =>
            findPositiveTabindex(
                readFileSync(`${root}/${path}`, 'utf8'),
                path,
            ).map(({ line, value }) => `${path}:${line} tabindex=${value}`),
        );

        expect(problems).toEqual([]);
    });
});

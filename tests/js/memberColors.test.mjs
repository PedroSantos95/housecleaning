import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { t } from '../../resources/js/lib/i18n.ts';
import {
    memberColorClasses,
    memberColorLabels,
    memberColors,
} from '../../resources/js/lib/memberColors.ts';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const css = read('resources/css/app.css');

/** The `--name: oklch(l c h)` values of a block, as OKLab. */
function colours(selector) {
    const block = css
        .split(`\n${selector} {`)[1]
        .split('\n}')[0]
        .matchAll(/--([a-z-]+): oklch\(([\d.]+) ([\d.]+) ([\d.]+)\)/g);

    return Object.fromEntries(
        [...block].map(([, name, l, c, h]) => {
            const angle = (Number(h) * Math.PI) / 180;

            return [
                name,
                [Number(l), c * Math.cos(angle), c * Math.sin(angle)],
            ];
        }),
    );
}

function luminance([l, a, b]) {
    const x = (l + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const y = (l - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const z = (l - 0.0894841775 * a - 1.291485548 * b) ** 3;
    const channels = [
        4.0767416621 * x - 3.3077115913 * y + 0.2309699292 * z,
        -1.2684380046 * x + 2.6097574011 * y - 0.3413193965 * z,
        -0.0041960863 * x - 0.7034186147 * y + 1.707614701 * z,
    ];

    for (const channel of channels) {
        assert.ok(channel > -0.002 && channel < 1.002, 'outside sRGB');
    }

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function contrast(one, other) {
    const [dark, light] = [luminance(one), luminance(other)].sort(
        (a, b) => a - b,
    );

    return (light + 0.05) / (dark + 0.05);
}

await test('the palette is the one the server hands out', () => {
    const cases = read('app/Enums/MemberColor.php').matchAll(
        /case \w+ = '(\w+)'/g,
    );

    assert.deepEqual(
        [...cases].map(([, key]) => key),
        Object.keys(memberColorClasses),
    );
    assert.equal(Object.keys(memberColorClasses).length, 10);
});

await test('each colour has a name of its own', () => {
    const names = memberColors.map((color) => t(memberColorLabels[color]));

    assert.equal(new Set(names).size, 10);
});

for (const selector of [':root', '.dark']) {
    await test(`calendar days without a leader are readable in ${selector}`, () => {
        const values = colours(selector);

        assert.ok(contrast(values.foreground, values.muted) >= 4.5);
        // Days to come have no fill.
        assert.ok(
            contrast(values['muted-foreground'], values.background) >= 4.5,
        );
    });

    await test(`member colours can be told apart in ${selector}`, () => {
        const values = colours(selector);
        const keys = Object.keys(memberColorClasses);

        for (const [index, key] of keys.entries()) {
            const colour = values[`member-${key}`];

            assert.ok(
                contrast(colour, values['member-foreground']) >= 4.5,
                `text on ${key}`,
            );
            assert.ok(
                contrast(colour, values.background) >= 3,
                `${key} on the page`,
            );

            for (const other of keys.slice(index + 1)) {
                const distance = Math.hypot(
                    ...values[`member-${other}`].map(
                        (value, axis) => value - colour[axis],
                    ),
                );

                assert.ok(distance >= 0.12, `${key} and ${other}: ${distance}`);
            }
        }
    });
}

// Writes plugin/src/strings.php from the texts the editor uses: node tools/strings.mjs
import { writeFileSync } from 'node:fs';
import { used } from '../tests/editor/strings.test.mjs';

const texts = used(), width = Math.max(...texts.map((t) => t.length)) + 2;
writeFileSync(new URL('../plugin/src/strings.php', import.meta.url), `<?php
/**
 * Texts of the editor. Written by tools/strings.mjs.
 *
 * @package goo1-builder
 */

defined( 'ABSPATH' ) || exit;

return [
${texts.map((t) => `\t${`'${t}'`.padEnd(width)} => __( '${t}', 'goo1-builder' ),`).join('\n')}
];
`);

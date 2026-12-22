import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { sources, toLegacy } from '../../tools/legacy.js';

describe('js/legacy (vieux Safari)', () => {
  it.each(sources())('%s est à jour (sinon : npm run legacy)', f => {
    const legacy = readFileSync(new URL(`../../js/legacy/${f}`, import.meta.url), 'utf8').replace(/\r\n/g, '\n');
    expect(legacy).toBe(toLegacy(f));
  });
});

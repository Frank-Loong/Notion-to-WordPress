import { expect, test } from 'vitest';
import { matchOptions, matchProperty } from './properties';

const property = (name: string) => ({ name, type: 'select', options: [] });

test('the first name that exists is used, in any case', () => {
  const properties = [property('status'), property('Stage')];
  expect(matchProperty('Status, Stage', properties)?.name).toBe('status');
  expect(matchProperty('State,Stage', properties)?.name).toBe('Stage');
  expect(matchProperty(' , ', properties)).toBeNull();
});

test('options are found in any case', () => {
  const options = ['Done', 'Idea', '已发布'];
  expect(matchOptions('done ，已发布,Live', options)).toEqual([
    'Done',
    '已发布',
  ]);
  expect(matchOptions('', options)).toEqual([]);
});

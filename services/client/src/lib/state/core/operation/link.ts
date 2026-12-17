import { type Layer, stages } from '@slink/lib/state/core/operation/types';

export function link<Next>(
  layers: readonly Layer<Next>[],
  start: Next,
  owner: 'mutation' | 'resource',
): Next {
  const groups = layers.flatMap(({ group }) => (group ? [group] : []));
  const repeated = groups.find(
    (group, index) => groups.indexOf(group) !== index,
  );
  if (repeated) throw new Error(`A ${owner} takes one ${repeated} operation.`);
  return layers
    .toSorted(
      (left, right) => stages.indexOf(left.stage) - stages.indexOf(right.stage),
    )
    .reduce((next, layer) => layer.wrap(next), start);
}

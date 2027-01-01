import { dagre } from '../lib/vendor.js';
import { BLOCKS } from './blocks.js';
import { enabledChannels } from './message.js';

export const NODE_WIDTH = 272;

// Results mode adds a stats strip to every block, so leave room for it below
// each block even when laying out in build mode.
const RESULTS_ROOM = 64;

function estimateHeight(node) {
  const def = BLOCKS[node.type];
  let h = 24 + 34 + 21 + def.summary(node.data).filter(Boolean).length * 19;
  if (node.type === 'message') h += 8 + enabledChannels(node.data.message).length * 24;
  if (def.outputs(node.data).length > 1) h += 50;
  return h;
}

export function layout(nodes, edges) {
  const g = new dagre.graphlib.Graph();
  g.setGraph({ rankdir: 'TB', nodesep: 64, ranksep: 72, marginx: 0, marginy: 0 });
  g.setDefaultEdgeLabel(() => ({}));
  for (const n of nodes) {
    const width = n.measured?.width ?? NODE_WIDTH;
    const height = (n.measured?.height ?? estimateHeight(n)) + RESULTS_ROOM;
    g.setNode(n.id, { width, height });
  }
  for (const e of edges) {
    g.setEdge(e.source, e.target);
  }
  dagre.layout(g);
  return nodes.map((n) => {
    const p = g.node(n.id);
    return { ...n, position: { x: Math.round(p.x - p.width / 2), y: Math.round(p.y - p.height / 2) } };
  });
}

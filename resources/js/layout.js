export const MAX_PER_ROW = 4;

/** @param {{fields: Object, layout: string[][]}} state */
export function positionOf({ layout }, uid) {
   const row = layout.findIndex((uids) => uids.includes(uid));

   return row === -1 ? null : { row, column: layout[row].indexOf(uid) };
}

export function titleOf({ fields }, uid) {
   return fields[uid].name.trim() || 'Untitled';
}

/** Names one field among the others, so two untitled fields can be told apart. */
export function nameOf(state, uid) {
   const { row, column } = positionOf(state, uid);
   const title = titleOf(state, uid);

   return state.fields[uid].name.trim() ? title : `${title}, row ${row + 1}, position ${column + 1}`;
}

export function toHandle(label) {
   const words = label
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .split(/[^a-zA-Z0-9]+/)
      .filter(Boolean)
      .map((word) => word.toLowerCase());

   const handle = words.map((word, index) => (index ? word[0].toUpperCase() + word.slice(1) : word)).join('');

   return /^[a-z]/.test(handle) ? handle : `field${handle}`;
}

export function uniqueHandle({ fields }, handle, uid = null) {
   const taken = new Set(
      Object.entries(fields)
         .filter(([key]) => key !== uid)
         .map(([, field]) => field.handle.toLowerCase()),
   );

   let candidate = handle;

   for (let number = 2; taken.has(candidate.toLowerCase()); number++) {
      candidate = `${handle}${number}`;
   }

   return candidate;
}

export function addField(state, uid, type, name) {
   const field = { type, handle: uniqueHandle(state, toHandle(name)), name, required: false };

   return { fields: { ...state.fields, [uid]: field }, layout: [...state.layout, [uid]] };
}

export function updateField(state, uid, changes) {
   return { ...state, fields: { ...state.fields, [uid]: { ...state.fields[uid], ...changes } } };
}

export function removeField(state, uid) {
   const fields = { ...state.fields };
   delete fields[uid];

   return { fields, layout: without(state.layout, uid) };
}

export function placeInNewRow(state, uid, index) {
   const before = without(state.layout.slice(0, index), uid);
   const after = without(state.layout.slice(index), uid);

   return { ...state, layout: [...before, [uid], ...after] };
}

export function placeBeside(state, uid, target, side) {
   const row = state.layout.find((uids) => uids.includes(target)) ?? [];

   if (uid === target || row.filter((item) => item !== uid).length >= MAX_PER_ROW) {
      return state;
   }

   const layout = without(state.layout, uid).map((uids) => {
      const index = uids.indexOf(target);

      return index === -1 ? uids : uids.toSpliced(side === 'before' ? index : index + 1, 0, uid);
   });

   return { ...state, layout };
}

/**
 * Up and down move between rows. Left and right move inside a row, or join the
 * row above or below when the field is alone in its row.
 */
export function moveField(state, uid, direction) {
   const { row, column } = positionOf(state, uid);
   const uids = state.layout[row];
   const alone = uids.length === 1;
   const above = state.layout[row - 1];
   const below = state.layout[row + 1];

   switch (direction) {
      case 'up':
         return alone ? (above ? placeInNewRow(state, uid, row - 1) : state) : placeInNewRow(state, uid, row);
      case 'down':
         return alone ? (below ? placeInNewRow(state, uid, row + 2) : state) : placeInNewRow(state, uid, row + 1);
      case 'left':
         if (alone) return above ? placeBeside(state, uid, above.at(-1), 'after') : state;
         return column > 0 ? placeBeside(state, uid, uids[column - 1], 'before') : state;
      case 'right':
         if (alone) return below ? placeBeside(state, uid, below[0], 'before') : state;
         return column < uids.length - 1 ? placeBeside(state, uid, uids[column + 1], 'after') : state;
      default:
         return state;
   }
}

export function canMove(state, uid, direction) {
   return moveField(state, uid, direction) !== state;
}

export function describePosition(state, uid) {
   const { row, column } = positionOf(state, uid);

   return `row ${row + 1} of ${state.layout.length}, position ${column + 1} of ${state.layout[row].length}`;
}

function without(layout, uid) {
   return layout.map((uids) => uids.filter((item) => item !== uid)).filter((uids) => uids.length > 0);
}

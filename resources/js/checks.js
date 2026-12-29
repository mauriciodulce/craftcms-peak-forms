/** The checks that can be made while typing. The server repeats them and has the last word. */
export function check({ fields }, uid, attribute, types) {
   const field = fields[uid];

   switch (attribute) {
      case 'name':
         return field.name.trim() ? null : 'Enter a label.';
      case 'handle':
         return checkHandle(fields, uid);
      case 'options':
         return types.find(({ value }) => value === field.type)?.hasOptions ? checkOptions(field.options ?? []) : null;
      default:
         return null;
   }
}

function checkHandle(fields, uid) {
   const { handle } = fields[uid];

   if (!/^[a-z]\w*$/i.test(handle)) {
      return 'Start with a letter and use only letters, numbers and underscores.';
   }

   const repeated = Object.entries(fields).some(
      ([key, other]) => key !== uid && other.handle.toLowerCase() === handle.toLowerCase(),
   );

   return repeated ? 'Another field already uses this handle.' : null;
}

function checkOptions(options) {
   if (options.length === 0) {
      return 'Enter at least one option.';
   }

   const repeated = options.find((option, index) => options.indexOf(option) !== index);

   return repeated === undefined ? null : `The option “${repeated}” is there more than once.`;
}

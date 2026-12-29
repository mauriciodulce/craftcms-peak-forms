import { placeBeside, placeInNewRow } from './layout.js';

export class Drag {
   uid = null;

   constructor(editor) {
      this.editor = editor;
   }

   start(event, uid) {
      this.uid = uid;
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', uid);
      // Chrome cancels the drag if the page changes during `dragstart`.
      requestAnimationFrame(() => this.editor.toggleAttribute('data-dragging', true));
   }

   end() {
      this.uid = null;
      this.editor.removeAttribute('data-dragging');
   }

   overCard(event, target) {
      const side = this.side(event);

      if (this.uid === null || placeBeside(this.editor.state, this.uid, target, side) === this.editor.state) {
         return;
      }

      event.preventDefault();
      event.currentTarget.dataset.drop = side;
   }

   overGap(event) {
      if (this.uid !== null) {
         event.preventDefault();
         event.currentTarget.dataset.drop = 'here';
      }
   }

   leave(event) {
      if (!event.currentTarget.contains(event.relatedTarget)) {
         delete event.currentTarget.dataset.drop;
      }
   }

   dropOnCard(event, target) {
      event.preventDefault();
      this.finish((state, uid) => placeBeside(state, uid, target, this.side(event)));
   }

   dropOnGap(event, index) {
      event.preventDefault();
      this.finish((state, uid) => placeInNewRow(state, uid, index));
   }

   finish(place) {
      const uid = this.uid;
      this.end();

      if (uid !== null) {
         this.editor.apply(place(this.editor.state, uid), uid);
      }
   }

   side(event) {
      const { left, width } = event.currentTarget.getBoundingClientRect();

      return event.clientX < left + width / 2 ? 'before' : 'after';
   }
}

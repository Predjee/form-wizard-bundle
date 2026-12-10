import { Command, Plugin } from '@ckeditor/ckeditor5-core';
import { Widget, toWidget, viewToModelPositionOutsideModelElement } from '@ckeditor/ckeditor5-widget';
import { color, radius, space } from '../../shared/ui/tokens';

const ATTRIBUTE = 'data-fw-variable';
const labels = new Map();
let stylesAdded = false;

// Mail text fields publish the labels of the current form; other editors never contain variables.
export function setVariableLabels(next) {
  labels.clear();
  next.forEach((label, name) => labels.set(name, label));
}

const labelFor = (name) => {
  const [variable, fallback] = name.split('|');
  const label = labels.get(variable) ?? variable;

  return fallback === undefined ? label : `${label} / ${fallback}`;
};

function addStyles() {
  if (stylesAdded || typeof document === 'undefined') {
    return;
  }
  stylesAdded = true;
  const style = document.createElement('style');
  style.textContent = `.ck-content .fw-variable-chip{display:inline-block;padding:0 ${space.s}px;margin:0 1px;border:1px solid ${color.accent};border-radius:${radius.pill}px;background:${color.accentWash};color:${color.infoText};font-size:.9em;line-height:1.5;white-space:nowrap}`
    + `.ck-content .fw-variable-chip.ck-widget_selected{outline:2px solid ${color.accent}}`;
  document.head.appendChild(style);
}

class InsertVariableCommand extends Command {
  execute({ name }) {
    const model = this.editor.model;
    model.change((writer) => {
      const variable = writer.createElement('fwVariable', { name });
      model.insertObject(variable, null, null, { setSelection: 'after' });
    });
  }

  refresh() {
    const model = this.editor.model;
    this.isEnabled = model.schema.checkChild(model.document.selection.focus.parent, 'fwVariable');
  }
}

// Shows {{tokens}} as label chips; the stored HTML keeps the token, so the server renders it unchanged.
export default class MailVariablePlugin extends Plugin {
  static get requires() {
    return [Widget];
  }

  static get pluginName() {
    return 'YiggleMailVariable';
  }

  init() {
    const editor = this.editor;
    addStyles();

    editor.model.schema.register('fwVariable', {
      inheritAllFrom: '$inlineObject',
      allowAttributes: ['name'],
    });

    editor.conversion.for('upcast').elementToElement({
      view: { name: 'span', attributes: { [ATTRIBUTE]: true } },
      model: (viewElement, { writer }) => writer.createElement('fwVariable', { name: viewElement.getAttribute(ATTRIBUTE) }),
    });

    editor.conversion.for('editingDowncast').elementToElement({
      model: 'fwVariable',
      view: (modelItem, { writer }) => {
        const name = modelItem.getAttribute('name');
        const chip = writer.createContainerElement('span', { class: 'fw-variable-chip', [ATTRIBUTE]: name, title: `{{${name}}}` });
        writer.insert(writer.createPositionAt(chip, 0), writer.createText(labelFor(name)));

        return toWidget(chip, writer);
      },
    });

    editor.conversion.for('dataDowncast').elementToElement({
      model: 'fwVariable',
      view: (modelItem, { writer }) => {
        const name = modelItem.getAttribute('name');
        const span = writer.createContainerElement('span', { [ATTRIBUTE]: name });
        writer.insert(writer.createPositionAt(span, 0), writer.createText(`{{${name}}}`));

        return span;
      },
    });

    editor.editing.mapper.on('viewToModelPosition', viewToModelPositionOutsideModelElement(editor.model, (viewElement) => viewElement.hasAttribute(ATTRIBUTE)));
    editor.commands.add('insertFwVariable', new InsertVariableCommand(editor));
  }
}

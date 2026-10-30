import React from 'react';

const STEP_ID_PATH = /^\/steps\/(\d+)\/id$/;

const newUuid = () =>
  globalThis.crypto?.randomUUID?.() ??
  'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
    const random = (Math.random() * 16) | 0;

    return (char === 'x' ? random : (random & 0x3) | 0x8).toString(16);
  });

// Gives new steps an id before the first save, so conditions can refer to them. Renders nothing.
export default class UuidField extends React.Component {
  componentDidMount() {
    this.ensureUnique();
  }

  componentDidUpdate() {
    this.ensureUnique();
  }

  ensureUnique() {
    const { dataPath, formInspector, onChange, value } = this.props;
    const match = STEP_ID_PATH.exec(dataPath);
    const steps = formInspector.getValueByPath('/steps') ?? [];
    const index = match ? Number(match[1]) : -1;
    const duplicate = value && Array.from(steps).some((step, stepIndex) => stepIndex < index && step?.id === value);

    if (!value || duplicate) {
      onChange(newUuid());
    }
  }

  render() {
    return null;
  }
}

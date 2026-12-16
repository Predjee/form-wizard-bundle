/** Compares with `Object.is`. The builder keeps its `steps` value immutable, so a new reference means a change. */
export function memoizeLast(compute) {
  let lastArgs = null;
  let lastResult;

  return (...args) => {
    if (lastArgs === null || args.length !== lastArgs.length || args.some((arg, index) => !Object.is(arg, lastArgs[index]))) {
      lastResult = compute(...args);
      lastArgs = args;
    }

    return lastResult;
  };
}

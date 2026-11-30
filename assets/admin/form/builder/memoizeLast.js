/**
 * Wraps `compute` so it runs again only when one of its arguments is no longer the same value (`Object.is`) as in the
 * previous call. The builder keeps its `steps` value immutable, so a new reference means a change (FW-914).
 */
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

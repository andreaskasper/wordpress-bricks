import { useRef, useState } from 'preact/hooks';

/** The current state with undo and redo. */
export function useHistory<T>(first: T) {
  const [state, setState] = useState({ past: [] as T[], now: first, future: [] as T[] });
  const latest = useRef(state), last = useRef({ key: '', at: 0 });
  const put = (next: typeof state) => { latest.current = next; setState(next); };
  return {
    now: state.now,
    latest: () => latest.current.now,
    canUndo: state.past.length > 0,
    canRedo: state.future.length > 0,
    /** Changes with the same key in quick succession, such as typing, form one step. */
    change(next: T, key = '') {
      const { past, now } = latest.current, at = Date.now();
      if (next === now) return;
      const joined = key !== '' && last.current.key === key && at - last.current.at < 1000;
      last.current = { key, at };
      put({ past: joined ? past : [...past.slice(-199), now], now: next, future: [] });
    },
    /** Takes over a new version of the same content, for example from the server, without a step. */
    replace(next: T) { put({ ...latest.current, now: next }); },
    undo() {
      const { past, now, future } = latest.current;
      last.current.key = '';
      if (past.length) put({ past: past.slice(0, -1), now: past.at(-1)!, future: [now, ...future] });
    },
    redo() {
      const { past, now, future } = latest.current;
      last.current.key = '';
      if (future.length) put({ past: [...past, now], now: future[0], future: future.slice(1) });
    },
  };
}

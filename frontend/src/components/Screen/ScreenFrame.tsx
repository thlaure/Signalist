import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import {
  readScreenState,
  readTrialState,
  saveScreenState,
  saveTrialState,
  type ScreenArticle,
} from '../../lib/screen';

/** The frame stops slow code by itself. This is for a frame that cannot even start. */
const MAX_WAIT = 10_000;
const MAX_HEIGHT = 30_000;

/** What public/screen.js says about a screen written by an AI. */
interface FrameMessage {
  type?: unknown;
  height?: unknown;
  missing?: unknown;
  state?: unknown;
  url?: unknown;
  mail?: unknown;
  error?: unknown;
}

interface ScreenFrameProps {
  code: string;
  articles: ScreenArticle[];
  /** Whose notes and filters to use on this device. */
  scope: string;
  isTrial: boolean;
  onMissing: (titles: string[]) => void;
  onFailure: (error: string) => void;
}

/**
 * Runs the code of a screen in a sandboxed frame. The code can only show things:
 * it has no session, no network, and only opens the links and emails it was given.
 * Mount it again (with a key) to run another code.
 */
export default function ScreenFrame({
  code,
  articles,
  scope,
  isTrial,
  onMissing,
  onFailure,
}: ScreenFrameProps) {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const frame = useRef<HTMLIFrameElement>(null);
  const isShown = useRef(false);
  const [height, setHeight] = useState(200);

  const readState = isTrial ? readTrialState : readScreenState;
  const saveState = isTrial ? saveTrialState : saveScreenState;

  const handleMessage = useEffectEvent((event: MessageEvent<FrameMessage | null>) => {
    const target = frame.current?.contentWindow;
    const message = event.data;
    if (!target || event.source !== target || !message) return;

    switch (message.type) {
      case 'ready':
        // The frame has no origin of its own, so there is none to name here.
        target.postMessage(
          { code, articles, state: readState(scope), locale: i18n.language },
          '*'
        );
        break;
      case 'shown': {
        isShown.current = true;
        if (typeof message.height === 'number') {
          setHeight(Math.min(Math.max(message.height, 0), MAX_HEIGHT));
        }
        const missing = new Set(Array.isArray(message.missing) ? message.missing : []);
        onMissing(articles.map(({ title }) => title).filter((title) => missing.has(title)));
        break;
      }
      case 'state':
        if (typeof message.state === 'string') saveState(scope, message.state);
        break;
      case 'open':
        if (articles.some(({ url }) => url === message.url)) {
          window.open(String(message.url), '_blank', 'noopener,noreferrer');
        }
        break;
      case 'mail':
        if (articles.some(({ mail }) => mail === message.mail)) {
          navigate(`/digests/${String(message.mail)}`);
        }
        break;
      case 'failed':
        onFailure(String(message.error));
        break;
    }
  });
  const handleSilence = useEffectEvent(() => {
    if (!isShown.current) onFailure('The screen takes too long to show.');
  });

  useEffect(() => {
    const listener = (event: MessageEvent) => handleMessage(event);
    window.addEventListener('message', listener);
    const timer = setTimeout(() => handleSilence(), MAX_WAIT);

    return () => {
      window.removeEventListener('message', listener);
      clearTimeout(timer);
    };
  }, []);

  return (
    <iframe
      ref={frame}
      src="/screen.html"
      sandbox="allow-scripts"
      title={t('screen.frame')}
      // The page inside keeps 4px around it for the focus ring.
      className="-mx-1 block w-[calc(100%+0.5rem)]"
      style={{ height }}
    />
  );
}

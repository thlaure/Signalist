import { useEffect, useEffectEvent, useRef, useState } from 'react';
import Box from '@mui/material/Box';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import {
  hasFrozen,
  markOpening,
  readScreenState,
  saveScreenState,
  unmarkOpening,
  type ScreenArticle,
  type ScreenState,
} from '../../lib/screen';

const MAX_WAIT = 8_000;
const MAX_HEIGHT = 30_000;

/** What public/screen.js says. Its code was written by an AI: nothing here is trusted. */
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
  screenId: string;
  code: string;
  articles: ScreenArticle[];
  /** Whose notes and filters to use on this device. */
  scope: string;
  onMissing: (titles: string[]) => void;
  onFailure: (error: string) => void;
}

/**
 * Runs the code of a screen in a sandboxed frame. The code can only show things:
 * it has no session, no network, and only opens the links and emails it was given.
 * Mount it again (with a key) to run another code.
 */
export default function ScreenFrame({
  screenId,
  code,
  articles,
  scope,
  onMissing,
  onFailure,
}: ScreenFrameProps) {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const frame = useRef<HTMLIFrameElement>(null);
  const isShown = useRef(false);
  const isOpening = useRef(false);
  const [height, setHeight] = useState(200);

  const endOpening = useEffectEvent(() => {
    if (isOpening.current) unmarkOpening(screenId);
    isOpening.current = false;
  });

  const fail = useEffectEvent((error: string) => {
    endOpening();
    onFailure(error);
  });

  const handleMessage = useEffectEvent((event: MessageEvent<FrameMessage | null>) => {
    const target = frame.current?.contentWindow;
    const message = event.data;
    if (!target || event.source !== target || !message) return;

    switch (message.type) {
      case 'ready':
        isOpening.current = true;
        if (hasFrozen(screenId)) {
          fail('The screen froze the page.');
          return;
        }
        markOpening(screenId);
        // The frame has no origin of its own, so there is none to name here.
        target.postMessage(
          { code, articles, state: readScreenState(scope), locale: i18n.language },
          '*'
        );
        break;
      case 'shown':
        isShown.current = true;
        endOpening();
        if (typeof message.height === 'number') {
          setHeight(Math.min(Math.max(message.height, 0), MAX_HEIGHT));
        }
        if (Array.isArray(message.missing)) onMissing(message.missing.map(String));
        break;
      case 'state':
        if (message.state !== null && typeof message.state === 'object') {
          saveScreenState(scope, message.state as ScreenState);
        }
        break;
      case 'open':
        if (articles.some(({ url }) => url === message.url)) {
          window.open(String(message.url), '_blank', 'noopener,noreferrer');
        }
        break;
      case 'mail':
        // Only a click opens an email: a screen must not leave by itself.
        if (
          navigator.userActivation?.isActive !== false &&
          articles.some(({ mail }) => mail === message.mail)
        ) {
          navigate(`/digests/${String(message.mail)}`);
        }
        break;
      case 'failed':
        fail(String(message.error));
        break;
    }
  });

  useEffect(() => {
    const listener = (event: MessageEvent) => handleMessage(event);
    window.addEventListener('message', listener);
    const timer = setTimeout(() => {
      if (!isShown.current) fail('The screen takes too long to show.');
    }, MAX_WAIT);

    return () => {
      window.removeEventListener('message', listener);
      clearTimeout(timer);
      endOpening();
    };
  }, [screenId]);

  return (
    <Box
      component="iframe"
      ref={frame}
      src="/screen.html"
      sandbox="allow-scripts"
      title={t('screen.frame')}
      sx={{ display: 'block', width: '100%', height, border: 0 }}
    />
  );
}

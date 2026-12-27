import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, ApiError, errorMessage, type Devotion } from '../api';
import { addDays, formatDayMonth, formatLong, isValidISO } from '../date';
import { languageLabel, languageName, useLanguage } from '../language';
import { Parallax } from '../parallax';
import { ListenButton } from '../components/ListenButton';
import { DropMark } from '../components/Logo';
import { IconArrow, IconBook, IconCheck, IconClock, IconCopy, IconShare, IconSparkle } from '../components/icons';
import { copyText, shareLink } from '../share';

function devotionSpeech(devotion: Devotion): string {
  return [devotion.title, devotion.verse, ...devotion.blocks.map((block) => block.body)].filter(Boolean).join('. ');
}

export function ReaderPage() {
  const { date = 'today' } = useParams();
  const { language, languages, setLanguageCode } = useLanguage();
  const isToday = date === 'today';

  const [devotion, setDevotion] = useState<Devotion | null>(null);
  const [state, setState] = useState<'loading' | 'ready' | 'notfound' | 'error'>('loading');
  const [error, setError] = useState('');
  const [fontStep, setFontStep] = useState(1);
  const [progress, setProgress] = useState(0);
  const [note, setNote] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;
    setState('loading');
    setError('');

    const request = isToday
      ? api.today(language.code)
      : isValidISO(date)
        ? api.devotion(date, language.code)
        : Promise.reject(new ApiError('That date is not valid.', 404));

    request
      .then((data) => {
        if (!active) return;
        setDevotion(data);
        setState('ready');
      })
      .catch((err) => {
        if (!active) return;
        setDevotion(null);

        if (err instanceof ApiError && err.status === 404) {
          setState('notfound');
        } else {
          setError(errorMessage(err));
          setState('error');
        }
      });

    return () => {
      active = false;
    };
  }, [date, language.code, isToday, reloadKey]);

  useEffect(() => {
    window.scrollTo({ top: 0 });
  }, [date]);

  useEffect(() => {
    if (state !== 'ready') {
      return undefined;
    }

    const onScroll = () => {
      const element = document.documentElement;
      const max = element.scrollHeight - window.innerHeight;
      setProgress(max > 0 ? Math.min(100, Math.max(0, (window.scrollY / max) * 100)) : 0);
    };

    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);

    return () => {
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('resize', onScroll);
    };
  }, [state]);

  useEffect(() => {
    if (state === 'ready' && devotion) {
      document.title = `${devotion.title} · Honey Drops`;
    }

    return () => {
      document.title = 'Honey Drops — A daily devotion for every soul';
    };
  }, [state, devotion]);

  const flash = (message: string) => {
    setNote(message);
    window.setTimeout(() => setNote(''), 2200);
  };

  if (state === 'loading') {
    return (
      <div className="reader-state">
        <div className="container-narrow state-card">
          <div className="spinner" aria-hidden="true" />
          <p>Opening the devotion…</p>
        </div>
      </div>
    );
  }

  if (state === 'notfound') {
    return (
      <div className="reader-state">
        <div className="container-narrow state-card">
          <DropMark size={42} />
          <h1>No devotion for that date.</h1>
          <p>
            {isToday
              ? 'A devotion for today has not been published yet. You can read any earlier day in the archive.'
              : `Nothing is published for ${isValidISO(date) ? formatDayMonth(date) : 'that date'} yet. Try another day, or read today's devotion.`}
          </p>
          <div className="state-card__actions">
            <Link to="/devotions/today" className="btn btn--dark">
              Read today's devotion <IconArrow size={16} />
            </Link>
            <Link to="/devotions" className="btn btn--outline">
              Browse the archive
            </Link>
          </div>
        </div>
      </div>
    );
  }

  if (state === 'error' || !devotion) {
    return (
      <div className="reader-state">
        <div className="container-narrow state-card">
          <DropMark size={42} />
          <h1>This devotion could not be loaded.</h1>
          <p>{error || 'Please try again in a moment.'}</p>
          <div className="state-card__actions">
            <button type="button" className="btn btn--dark" onClick={() => setReloadKey((key) => key + 1)}>
              Try again
            </button>
            <Link to="/devotions" className="btn btn--outline">
              Browse the archive
            </Link>
          </div>
        </div>
      </div>
    );
  }

  const url = `${window.location.origin}/devotions/${devotion.date}`;
  const requestedNative = languageLabel(languages, devotion.requested_language);
  const usedNative = languageLabel(languages, devotion.language);
  const speech = devotionSpeech(devotion);

  return (
    <article className="reader">
      <div className="reading-progress" aria-hidden="true">
        <i style={{ width: `${progress}%` }} />
      </div>

      <div className="reader__backdrop" aria-hidden="true">
        <Parallax speed={0.14} max={120} className="reader__orb reader__orb--one" />
        <Parallax speed={-0.1} max={140} className="reader__orb reader__orb--two" />
      </div>

      <header className="reader__header container-narrow">
        <div className="reader__topline">
          <Link to="/devotions" className="back-link">
            ← The Archive
          </Link>
          {isToday && <span className="pill pill--gold">TODAY</span>}
        </div>

        <p className="eyebrow">{formatLong(devotion.date).toUpperCase()}</p>
        <h1 className="reader__title">{devotion.title}</h1>

        {devotion.verse && (
          <blockquote className="reader__verse">
            <p>{devotion.verse}</p>
            {devotion.read_reference && <cite>{devotion.read_reference}</cite>}
          </blockquote>
        )}

        <div className="reader__meta">
          {devotion.read_reference && (
            <span className="pill">
              <IconBook size={14} /> {devotion.read_reference}
            </span>
          )}
          <span className="pill">
            <IconClock size={14} /> {devotion.read_minutes} min read
          </span>
          <span className="pill">
            <IconSparkle size={14} /> {languageName(languages, devotion.language)}
          </span>
        </div>

        <div className="reader__langs" role="group" aria-label="Reading language">
          <span>READ IN</span>
          {languages.map((item) => (
            <button
              key={item.code}
              type="button"
              lang={item.code}
              className={item.code === devotion.requested_language ? 'is-active' : ''}
              onClick={() => setLanguageCode(item.code)}
            >
              {item.native_name}
            </button>
          ))}
        </div>

        <div className="reader__tools">
          <div className="font-control" role="group" aria-label="Text size">
            <button
              type="button"
              aria-label="Smaller text"
              disabled={fontStep === 0}
              onClick={() => setFontStep((step) => Math.max(0, step - 1))}
            >
              A−
            </button>
            <span>{['Small', 'Medium', 'Large'][fontStep]}</span>
            <button
              type="button"
              aria-label="Larger text"
              disabled={fontStep === 2}
              onClick={() => setFontStep((step) => Math.min(2, step + 1))}
            >
              A+
            </button>
          </div>

          <ListenButton text={speech} langCode={devotion.language} label="Listen" stopLabel="Stop" />

          <button
            type="button"
            className="btn btn--ghost btn--small"
            onClick={async () => flash((await copyText(url)) ? 'Link copied' : 'Could not copy')}
          >
            <IconCopy size={14} /> Copy link
          </button>

          <button
            type="button"
            className="btn btn--ghost btn--small"
            onClick={async () => {
              const result = await shareLink(devotion.title, devotion.verse || devotion.read_reference, url);
              flash(result === 'copied' ? 'Link copied' : result === 'shared' ? 'Shared' : 'Could not share');
            }}
          >
            <IconShare size={14} /> Share
          </button>

          {note && (
            <em className="share-note share-note--inline">
              <IconCheck size={13} /> {note}
            </em>
          )}
        </div>

        {devotion.is_fallback && (
          <div className="reader__notice" role="status">
            <span>
              This devotion is not yet available in <strong>{requestedNative}</strong>. Showing the {usedNative} version.
            </span>
            {devotion.language !== language.code && (
              <button type="button" className="text-link" onClick={() => setLanguageCode(devotion.language)}>
                Read in {usedNative}
              </button>
            )}
          </div>
        )}
      </header>

      <div className="container-narrow">
        <div className={`reader-paper reader-paper--size-${fontStep}`} lang={devotion.language}>
          {devotion.blocks.map((block, index) => {
            if (block.type === 'heading') {
              return (
                <h2 key={index} className="block-heading">
                  {block.body}
                </h2>
              );
            }

            if (block.type === 'prayer') {
              return (
                <section key={index} className="prayer-card prayer-card--reader">
                  <div className="prayer-card__head">
                    <DropMark size={28} />
                    <span>PRAYER</span>
                  </div>
                  <p>{block.body}</p>
                </section>
              );
            }

            return (
              <p key={index} className={index === 0 ? 'block-paragraph block-paragraph--lead' : 'block-paragraph'}>
                {block.body}
              </p>
            );
          })}

          <div className="reader-paper__sign">
            <DropMark size={22} />
            <span>Honey Drops · For every soul</span>
          </div>
        </div>
      </div>

      <footer className="reader__footer container-narrow">
        <Link to="/devotions" className="btn btn--ghost btn--small">
          ← Back to the archive
        </Link>

        <nav className="reader__pager" aria-label="Previous and next day">
          <Link to={`/devotions/${addDays(devotion.date, -1)}`} className="pager-card">
            <small>← PREVIOUS DAY</small>
            <strong>{formatDayMonth(addDays(devotion.date, -1))}</strong>
          </Link>
          <Link to={`/devotions/${addDays(devotion.date, 1)}`} className="pager-card pager-card--next">
            <small>NEXT DAY →</small>
            <strong>{formatDayMonth(addDays(devotion.date, 1))}</strong>
          </Link>
        </nav>
      </footer>
    </article>
  );
}

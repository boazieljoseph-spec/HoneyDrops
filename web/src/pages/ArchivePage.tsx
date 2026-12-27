import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage, type DevotionSummary } from '../api';
import { MONTHS, parseISO, weekdayName } from '../date';
import { useLanguage } from '../language';
import { Reveal } from '../parallax';
import { ArchiveExplorer } from '../components/ArchiveExplorer';
import { PageHero } from '../components/PageHero';
import { IconArrow } from '../components/icons';

export function ArchivePage() {
  const { language } = useLanguage();
  const now = new Date();
  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [items, setItems] = useState<DevotionSummary[]>([]);
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');

  const handleMonthChange = useCallback((nextYear: number, nextMonth: number) => {
    setYear(nextYear);
    setMonth(nextMonth);
  }, []);

  useEffect(() => {
    let active = true;
    setState('loading');

    api
      .month(year, month, language.code)
      .then((list) => {
        if (!active) return;
        setItems(list);
        setState('ready');
      })
      .catch((err) => {
        if (!active) return;
        setError(errorMessage(err));
        setState('error');
      });

    return () => {
      active = false;
    };
  }, [year, month, language.code]);

  return (
    <>
      <PageHero eyebrow="THE ARCHIVE · SINCE 1 JANUARY 2019" title="Every word," accent="kept for you.">
        <p>
          Search by date or browse month by month. Every devotion is here to revisit, save and share. Days marked with a
          hollow dot are shown in English until a translation arrives.
        </p>
      </PageHero>

      <section className="section archive-page">
        <div className="container">
          <div className="archive-layout">
            <aside className="archive-side">
              <div className="archive-side__intro">
                <p className="eyebrow eyebrow--gold">ARCHIVE CALENDAR</p>
                <h2 className="section-title section-title--light">
                  Pick a day <em>to revisit.</em>
                </h2>
                <p className="archive-side__lead">
                  Days with a dot have a devotion. Hollow dots show English until the translation arrives.
                </p>
                <div className="archive-legend">
                  <span>
                    <i className="archive-legend__dot" aria-hidden="true" />
                    Devotion
                  </span>
                  <span>
                    <i className="archive-legend__dot archive-legend__dot--hollow" aria-hidden="true" />
                    English only
                  </span>
                </div>
              </div>

              <div className="archive-side__calendar">
                <ArchiveExplorer showIntro={false} onMonthChange={handleMonthChange} />
              </div>
            </aside>

            <div className="archive-main">
              <div className="archive-list-head">
                <div>
                  <p className="eyebrow">
                    {MONTHS[month - 1].toUpperCase()} {year}
                  </p>
                  <h2 className="section-title">
                    {state === 'ready' ? items.length : '—'} {items.length === 1 ? 'devotion' : 'devotions'}{' '}
                    <em>in this month.</em>
                  </h2>
                </div>
                <Link to="/devotions/today" className="btn btn--outline btn--small">
                  Read today's devotion <IconArrow size={15} />
                </Link>
              </div>

              {state === 'loading' && <p className="small-note">Loading devotions…</p>}

              {state === 'error' && (
                <div className="empty-state">
                  <h3>These devotions could not be loaded.</h3>
                  <p>{error}</p>
                </div>
              )}

              {state === 'ready' && items.length === 0 && (
                <div className="empty-state">
                  <h3>No devotions in {MONTHS[month - 1]} {year}.</h3>
                  <p>Choose another month in the calendar.</p>
                </div>
              )}

              {state === 'ready' && items.length > 0 && (
                <div className="devotion-list">
                  {items.map((item, index) => (
                    <Reveal key={item.date} delay={Math.min(index * 35, 280)}>
                      <Link to={`/devotions/${item.date}`} className="devotion-row">
                        <span className="devotion-row__day">
                          <strong>{parseISO(item.date).getDate()}</strong>
                          <small>{MONTHS[month - 1].slice(0, 3).toUpperCase()}</small>
                        </span>
                        <span className="devotion-row__main">
                          <small>{weekdayName(item.date)}</small>
                          <strong>{item.title}</strong>
                          <span>
                            {item.read_reference || 'Daily devotion'}
                            {item.is_fallback ? ' · in English' : ''}
                          </span>
                        </span>
                        <span className="round-arrow">
                          <IconArrow size={15} />
                        </span>
                      </Link>
                    </Reveal>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      </section>
    </>
  );
}

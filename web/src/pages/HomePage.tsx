import { useEffect, useRef, useState, type MouseEvent as ReactMouseEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, ApiError, assetUrl, type Devotion, type DownloadItem, type EditorMessage } from '../api';
import { formatLong, formatShort, isValidISO, monthYearLabel, todayISO } from '../date';
import { languageName, useLanguage } from '../language';
import { Reveal, TiltCard } from '../parallax';
import { ArchiveExplorer } from '../components/ArchiveExplorer';
import { HeroScene } from '../components/HeroScene';
import { ListenButton } from '../components/ListenButton';
import { DropMark } from '../components/Logo';
import {
  IconArrow,
  IconBook,
  IconCalendar,
  IconClock,
  IconCopy,
  IconDownload,
  IconMail,
  IconShare,
  IconSparkle,
} from '../components/icons';
import { copyText, shareLink } from '../share';

const STATS = [
  { value: '2,900+', label: 'Devotions in the archive' },
  { value: '4', label: 'Languages to read and download' },
  { value: 'Daily', label: 'A new devotion every morning' },
  { value: 'Free', label: 'To read, share and revisit' },
];

const LANGUAGE_TONES = ['forest', 'peach', 'mint', 'blush'];

function devotionSpeech(devotion: Devotion): string {
  return [devotion.title, devotion.verse, ...devotion.blocks.map((block) => block.body)].filter(Boolean).join('. ');
}

export function HomePage() {
  const navigate = useNavigate();
  const { language, languages } = useLanguage();
  const heroRef = useRef<HTMLElement>(null);

  const [today, setToday] = useState<Devotion | null>(null);
  const [todayState, setTodayState] = useState<'loading' | 'ready' | 'none' | 'error'>('loading');
  const [editor, setEditor] = useState<EditorMessage | null>(null);
  const [downloads, setDownloads] = useState<DownloadItem[]>([]);
  const [dateInput, setDateInput] = useState(todayISO());
  const [shareNote, setShareNote] = useState('');

  useEffect(() => {
    let active = true;
    setTodayState('loading');

    api
      .today(language.code)
      .then((devotion) => {
        if (!active) return;
        setToday(devotion);
        setTodayState('ready');
      })
      .catch((error) => {
        if (!active) return;
        setToday(null);
        setTodayState(error instanceof ApiError && error.status === 404 ? 'none' : 'error');
      });

    return () => {
      active = false;
    };
  }, [language.code]);

  useEffect(() => {
    let active = true;

    api
      .editorMessages()
      .then((list) => {
        if (list.length === 0) return null;
        return api
          .editorMessage(list[0].month_year, language.code)
          .catch(() => api.editorMessage(list[0].month_year, 'en'));
      })
      .then((message) => {
        if (active && message) setEditor(message);
      })
      .catch(() => undefined);

    return () => {
      active = false;
    };
  }, [language.code]);

  useEffect(() => {
    api
      .downloads({ year: new Date().getFullYear() })
      .then((response) => setDownloads(response.data))
      .catch(() => undefined);
  }, []);

  const latestDownload = (code: string): DownloadItem | undefined =>
    downloads
      .filter((item) => item.language === code)
      .sort((a, b) => b.year - a.year || b.month - a.month)[0];

  const handleHeroMove = (event: ReactMouseEvent<HTMLElement>) => {
    const element = heroRef.current;
    if (!element) return;
    const rect = element.getBoundingClientRect();
    const x = (event.clientX - rect.left) / rect.width - 0.5;
    const y = (event.clientY - rect.top) / rect.height - 0.5;
    element.style.setProperty('--mx', (x * 2).toFixed(3));
    element.style.setProperty('--my', (y * 2).toFixed(3));
  };

  const handleHeroLeave = () => {
    const element = heroRef.current;
    if (!element) return;
    element.style.setProperty('--mx', '0');
    element.style.setProperty('--my', '0');
  };

  const openDate = (value: string) => {
    if (isValidISO(value)) {
      navigate(`/devotions/${value}`);
    }
  };

  const shareDevotion = async () => {
    if (!today) return;
    const url = `${window.location.origin}/devotions/${today.date}`;
    const result = await shareLink(today.title, today.verse || today.read_reference, url);
    setShareNote(result === 'copied' ? 'Link copied' : result === 'shared' ? 'Shared' : 'Could not share');
    window.setTimeout(() => setShareNote(''), 2400);
  };

  const paragraphs = today ? today.blocks.filter((block) => block.type === 'paragraph') : [];
  const previewParagraphs = paragraphs.slice(0, 3);
  const prayerBlock = today ? today.blocks.find((block) => block.type === 'prayer') : undefined;
  const heroVerse = today?.verse ? today.verse.replace(/^["“]/, '') : '';

  const editorParts = editor ? monthYearLabel(editor.month_year) : null;
  const editorPreview = editor
    ? editor.paragraphs.filter((paragraph) => paragraph.length > 40).slice(0, 2).join(' ')
    : '';

  return (
    <>
      <section
        className="hero"
        ref={heroRef}
        onMouseMove={handleHeroMove}
        onMouseLeave={handleHeroLeave}
      >
        <HeroScene />

        <div className="container hero__content">
          <div className="hero__copy">
            <p className="eyebrow eyebrow--gold">EL-SHADDAI LITERATURE MINISTRIES · CHENNAI</p>
            <h1 className="hero__title">
              Honey for your soul,
              <br />
              <em>every morning.</em>
            </h1>
            <p className="hero__lead">
              A short daily devotion, a verse to carry and a prayer to begin again. Read it in English, Tamil, Telugu or
              Hindi.
            </p>
            <div className="hero__actions">
              <Link to="/devotions/today" className="btn btn--gold btn--large">
                Read today's devotion <IconArrow size={17} />
              </Link>
              <Link to="/devotions" className="btn btn--glass btn--large">
                Browse the archive
              </Link>
            </div>
            <ul className="hero__facts">
              <li>
                <IconSparkle size={14} /> Daily since 2019
              </li>
              <li>
                <IconBook size={14} /> 2,900+ devotions
              </li>
              <li>
                <IconSparkle size={14} /> Always free
              </li>
            </ul>
          </div>

          <aside className="hero-card" aria-label="Today's devotion">
            {todayState === 'ready' && today ? (
              <>
                <div className="hero-card__top">
                  <span className="hero-card__label">
                    <i /> TODAY'S DEVOTION
                  </span>
                  <span className="hero-card__date">{formatShort(today.date)} {today.date.slice(0, 4)}</span>
                </div>
                <h2 className="hero-card__title">{today.title}</h2>
                {heroVerse && <blockquote className="hero-card__verse">“{heroVerse}”</blockquote>}
                <div className="hero-card__foot">
                  <span className="hero-card__ref">{today.read_reference}</span>
                  <Link to={`/devotions/${today.date}`} className="hero-card__link">
                    Read today's devotion <span className="round-arrow round-arrow--gold"><IconArrow size={14} /></span>
                  </Link>
                </div>
              </>
            ) : (
              <div className="hero-card__placeholder">
                <span className="hero-card__label">
                  <i /> TODAY'S DEVOTION
                </span>
                {todayState === 'loading' ? (
                  <p>Opening today's word…</p>
                ) : todayState === 'none' ? (
                  <>
                    <p>No devotion is published for today yet.</p>
                    <Link to="/devotions" className="hero-card__link">
                      Browse the archive <span className="round-arrow round-arrow--gold"><IconArrow size={14} /></span>
                    </Link>
                  </>
                ) : (
                  <p>Today's devotion is not available right now. Please try again in a moment.</p>
                )}
              </div>
            )}
          </aside>
        </div>

        <a href="#today" className="hero__scroll" aria-label="Scroll to today's devotion">
          <span>SCROLL</span>
          <i />
        </a>
      </section>

      <div className="stats-strip">
        <div className="container stats-strip__grid">
          {STATS.map((stat, index) => (
            <div className="stat" key={stat.label}>
              <strong>{index === 1 ? languages.length : stat.value}</strong>
              <span>{stat.label}</span>
            </div>
          ))}
        </div>
      </div>

      <section className="section today-section" id="today">
        <div className="container">
          <div className="section-head">
            <div>
              <p className="eyebrow">{today ? formatLong(today.date).toUpperCase() : formatLong(todayISO()).toUpperCase()}</p>
              <h2 className="section-title">Today's Devotion</h2>
            </div>
            <label className="date-pill">
              <span className="date-pill__icon">
                <IconCalendar size={17} />
              </span>
              <span className="date-pill__text">
                <small>SELECT A DATE</small>
                <input
                  type="date"
                  value={dateInput}
                  aria-label="Select a date"
                  onChange={(event) => {
                    setDateInput(event.target.value);
                    openDate(event.target.value);
                  }}
                />
              </span>
            </label>
          </div>

          {todayState === 'ready' && today ? (
            <div className="today-grid">
              <aside className="today-aside">
                <Reveal>
                  <figure className="today-photo">
                    <img src={assetUrl('/images/today-nativity.jpg')} alt="Nativity scene under a starry sky" loading="lazy" />
                    <span className="today-photo__badge">
                      <IconSparkle size={12} /> HONEY DROPS DAILY
                    </span>
                    <span className="today-photo__date">{formatShort(today.date)}</span>
                    <figcaption>Honey Drops for every soul</figcaption>
                  </figure>
                </Reveal>

                <div className="info-card">
                  <div className="info-row">
                    <span>READ</span>
                    <strong>{today.read_reference || '—'}</strong>
                  </div>
                  <div className="info-row">
                    <span>READING TIME</span>
                    <strong>{today.read_minutes} minutes</strong>
                  </div>
                  <div className="info-row">
                    <span>LANGUAGE</span>
                    <strong>{languageName(languages, today.language)}</strong>
                  </div>
                  <ListenButton
                    text={devotionSpeech(today)}
                    langCode={today.language}
                    className="btn btn--outline btn--block"
                  />
                </div>

                <div className="share-row">
                  <span>SHARE</span>
                  <button
                    type="button"
                    className="icon-btn"
                    aria-label="Copy link to this devotion"
                    onClick={async () => {
                      const ok = await copyText(`${window.location.origin}/devotions/${today.date}`);
                      setShareNote(ok ? 'Link copied' : 'Could not copy');
                      window.setTimeout(() => setShareNote(''), 2400);
                    }}
                  >
                    <IconCopy size={15} />
                  </button>
                  <button type="button" className="icon-btn" aria-label="Share this devotion" onClick={shareDevotion}>
                    <IconShare size={15} />
                  </button>
                  {shareNote && <em className="share-note">{shareNote}</em>}
                </div>

                <Link to="/devotions" className="pick-more">
                  <span className="pick-more__icon">
                    <IconCalendar size={17} />
                  </span>
                  <span>
                    <small>LOOKING FOR ANOTHER DAY?</small>
                    <strong>Pick a date from the archive</strong>
                  </span>
                  <IconArrow size={16} />
                </Link>
              </aside>

              <article className="today-main">
                <Reveal>
                  <div className="today-main__meta">
                    <span className="pill pill--gold">
                      <IconSparkle size={12} /> Daily devotion
                    </span>
                    <span className="pill">
                      <IconClock size={13} /> {today.read_minutes} min read
                    </span>
                    {today.is_fallback && (
                      <span className="pill pill--note">
                        Showing English · {languageName(languages, language.code)} coming soon
                      </span>
                    )}
                  </div>

                  <h3 className="today-main__title">{today.title}</h3>

                  {today.verse && (
                    <blockquote className="verse-quote">
                      <p>{today.verse}</p>
                      {today.read_reference && <cite>{today.read_reference}</cite>}
                    </blockquote>
                  )}

                  <div className="today-main__body">
                    {previewParagraphs.map((block, index) => (
                      <p key={index}>{block.body}</p>
                    ))}
                  </div>

                  {prayerBlock && (
                    <div className="prayer-card">
                      <div className="prayer-card__head">
                        <DropMark size={26} />
                        <span>PRAYER</span>
                      </div>
                      <p>{prayerBlock.body}</p>
                    </div>
                  )}

                  <div className="today-main__actions">
                    <Link to={`/devotions/${today.date}`} className="btn btn--dark">
                      Read full devotion <IconArrow size={16} />
                    </Link>
                    <ListenButton
                      text={devotionSpeech(today)}
                      langCode={today.language}
                      label={`Listen · ${today.read_minutes} min`}
                    />
                  </div>
                </Reveal>
              </article>
            </div>
          ) : (
            <div className="empty-state">
              {todayState === 'loading' ? (
                <p>Opening today's devotion…</p>
              ) : todayState === 'none' ? (
                <>
                  <h3>No devotion is published for today yet.</h3>
                  <p>Look up any other date in the archive. Every reading since 1 January 2019 is there.</p>
                  <Link to="/devotions" className="btn btn--dark">
                    Browse the archive <IconArrow size={16} />
                  </Link>
                </>
              ) : (
                <>
                  <h3>Today's devotion could not be loaded.</h3>
                  <p>The content server did not answer. Please try again in a moment.</p>
                </>
              )}
            </div>
          )}
        </div>
      </section>

      <section className="archive-band">
        <div className="container">
          <Reveal>
            <ArchiveExplorer />
          </Reveal>
        </div>
      </section>

      <section className="section languages-section">
        <div className="container">
          <Reveal>
            <div className="section-head section-head--center">
              <p className="eyebrow">READ IT IN YOUR LANGUAGE</p>
              <h2 className="section-title">
                God's Word speaks <em>your language.</em>
              </h2>
              <p className="section-lead">
                Choose a language and take a full month of devotions with you — a clean PDF for your phone, tablet or print.
              </p>
            </div>
          </Reveal>

          <div className="language-grid">
            {languages.map((item, index) => {
              const latest = latestDownload(item.code);
              const tone = LANGUAGE_TONES[index % LANGUAGE_TONES.length];
              const inner = (
                <>
                  <div className="language-card__top">
                    {item.code === 'en' ? <span className="language-card__badge">MOST READ</span> : <span className="language-card__code">{item.code.toUpperCase()}</span>}
                    <span className="language-card__icon">
                      <IconDownload size={15} />
                    </span>
                  </div>
                  <span className="language-card__native">{item.native_name}</span>
                  <div className="language-card__foot">
                    <div>
                      <strong>{item.name}</strong>
                      <small>{latest ? `${latest.month_name} ${latest.year} · PDF` : 'PDF coming soon'}</small>
                    </div>
                    <span className="language-card__arrow">
                      <IconArrow size={15} />
                    </span>
                  </div>
                </>
              );

              return (
                <Reveal key={item.code} delay={index * 70}>
                  <TiltCard className={`language-card language-card--${tone}`}>
                    {latest ? (
                      <a href={latest.url} download={latest.filename} className="language-card__link">
                        {inner}
                      </a>
                    ) : (
                      <Link to="/downloads" className="language-card__link">
                        {inner}
                      </Link>
                    )}
                  </TiltCard>
                </Reveal>
              );
            })}
          </div>

          <p className="section-foot-note">
            Looking for another month? <Link to="/downloads">Browse past PDFs <IconArrow size={14} /></Link>
          </p>
        </div>
      </section>

      <section className="section editors-section">
        <div className="container editors-grid">
          <Reveal className="editors-visual">
            <div className="photo-frame">
              <img src={assetUrl('/images/editors-desk.jpg')} alt="Hands folded in prayer over an open Bible" loading="lazy" />
              <span className="photo-frame__label">
                <DropMark size={26} />
                <span>
                  <small>FROM THE EDITORS</small>
                  <strong>Samuel Premraj &amp; Manjula Premraj</strong>
                </span>
              </span>
            </div>
          </Reveal>

          <Reveal delay={100}>
            <div className="editors-copy">
              <p className="eyebrow">
                FROM THE EDITOR'S DESK{editorParts ? ` · ${editorParts.month} ${editorParts.year}` : ''}
              </p>
              <h2 className="section-title">
                A letter for <em>the season.</em>
              </h2>
              {editor ? (
                <>
                  {editor.quote && (
                    <blockquote className="letter-quote">
                      <p>“{editor.quote}”</p>
                      {editor.quote_reference && <cite>{editor.quote_reference}</cite>}
                    </blockquote>
                  )}
                  {editorPreview && <p className="editors-preview">{editorPreview}</p>}
                  <div className="editors-sign">
                    <span className="monogram">SP</span>
                    <span className="monogram monogram--gold">MP</span>
                    <div>
                      <strong>Samuel Premraj &amp; Manjula Premraj</strong>
                      <small>Editors, Honey Drops</small>
                    </div>
                    <Link to="/editors-desk" className="text-link">
                      Read the letter <span className="round-arrow"><IconArrow size={14} /></span>
                    </Link>
                  </div>
                  {editor.is_fallback && (
                    <p className="small-note">Showing the English letter. Other languages will follow as translations arrive.</p>
                  )}
                </>
              ) : (
                <p className="section-lead">The editor's letter will appear here soon.</p>
              )}
            </div>
          </Reveal>
        </div>
      </section>

      <section className="section support-section">
        <div className="container">
          <Reveal>
            <div className="support-banner">
              <div className="support-banner__copy">
                <p className="eyebrow eyebrow--gold">SUPPORT THE MISSION</p>
                <h2 className="section-title section-title--light">
                  Keep a good thing <em>growing.</em>
                </h2>
                <p className="section-lead section-lead--light">
                  Honey Drops is free for every reader. Your support helps us share the Word in four languages, print copies
                  for those who need them, and keep the devotion coming every morning.
                </p>
                <div className="support-banner__actions">
                  <Link to="/support" className="btn btn--gold">
                    Support the ministry <IconArrow size={16} />
                  </Link>
                  <Link to="/contact" className="btn btn--glass">
                    Contact the office
                  </Link>
                </div>
                <p className="support-banner__note">
                  <IconMail size={15} /> To give by NEFT or mobile transfer, write to
                  <br className="note-break" />
                  <a href="mailto:honeydrops.dailydevotion@gmail.com">honeydrops.dailydevotion@gmail.com</a>
                  <br className="note-break" />
                  or call +91 94444 56177.
                </p>
              </div>

              <div className="support-banner__visual">
                <img src={assetUrl('/images/support-seedling.jpg')} alt="Hands holding a young seedling" loading="lazy" />
                <div className="support-badge">
                  <span className="support-badge__icon">
                    <DropMark size={26} />
                  </span>
                  <span>
                    <small>DAILY SINCE 2019</small>
                    <strong>2,900+ devotions shared</strong>
                  </span>
                </div>
              </div>
            </div>
          </Reveal>
        </div>
      </section>
    </>
  );
}

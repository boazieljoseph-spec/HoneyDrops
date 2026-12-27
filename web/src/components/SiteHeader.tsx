import { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import { useLanguage } from '../language';
import { Logo } from './Logo';

const NAV = [
  { to: '/devotions/today', label: "Today's Devotion", match: 'devotion' },
  { to: '/devotions', label: 'Archive', match: 'archive' },
  { to: '/editors-desk', label: "Editor's Desk", match: 'editors' },
  { to: '/downloads', label: 'Downloads', match: 'downloads' },
  { to: '/support', label: 'Support Us', match: 'support' },
  { to: '/contact', label: 'Contact', match: 'contact' },
];

export function SiteHeader() {
  const location = useLocation();
  const { languages, language, setLanguageCode } = useLanguage();
  const [scrolled, setScrolled] = useState(false);
  const [langOpen, setLangOpen] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const langRef = useRef<HTMLDivElement>(null);
  const overlay = location.pathname === '/';

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 24);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  useEffect(() => {
    setMenuOpen(false);
    setLangOpen(false);
  }, [location.pathname]);

  useEffect(() => {
    const onOpen = () => setMenuOpen(true);
    window.addEventListener('honey:open-menu', onOpen);
    return () => window.removeEventListener('honey:open-menu', onOpen);
  }, []);

  useEffect(() => {
    const onClick = (event: MouseEvent) => {
      if (langRef.current && !langRef.current.contains(event.target as Node)) {
        setLangOpen(false);
      }
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setLangOpen(false);
        setMenuOpen(false);
      }
    };
    document.addEventListener('mousedown', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onClick);
      document.removeEventListener('keydown', onKey);
    };
  }, []);

  const solid = scrolled || !overlay;

  const isActive = (match: string, pathname: string): boolean => {
    if (match === 'devotion') return /^\/devotions\/\d{4}-\d{2}-\d{2}$/.test(pathname);
    if (match === 'archive') return pathname === '/devotions';
    return pathname.startsWith('/' + match.split('-')[0]);
  };

  return (
    <>
    <header className={`site-header ${solid ? 'is-solid' : ''} ${menuOpen ? 'is-open' : ''}`}>
      <div className="site-header__inner container">
        <Link to="/" className="site-header__brand" aria-label="Honey Drops home">
          <Logo tone="light" />
        </Link>

        <nav className="site-nav" aria-label="Main navigation">
          {NAV.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to === '/devotions'}
              className={({ isActive: navActive }) =>
                `site-nav__link ${navActive || isActive(item.match, location.pathname) ? 'is-active' : ''}`
              }
            >
              {item.label}
            </NavLink>
          ))}
        </nav>

        <div className="site-header__actions">
          <div className="lang-switch" ref={langRef}>
            <button
              type="button"
              className="lang-switch__button"
              aria-expanded={langOpen}
              aria-haspopup="listbox"
              onClick={() => setLangOpen((open) => !open)}
            >
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <circle cx="12" cy="12" r="9" />
                <path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" />
              </svg>
              <span>{language.code.toUpperCase()}</span>
            </button>

            {langOpen && (
              <ul className="lang-switch__menu" role="listbox" aria-label="Choose language">
                {languages.map((item) => (
                  <li key={item.code}>
                    <button
                      type="button"
                      role="option"
                      aria-selected={item.code === language.code}
                      className={item.code === language.code ? 'is-active' : ''}
                      onClick={() => {
                        setLanguageCode(item.code);
                        setLangOpen(false);
                      }}
                    >
                      <span className="lang-switch__native">{item.native_name}</span>
                      <span className="lang-switch__name">{item.name}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>

          <Link to="/devotions/today" className="btn btn--gold btn--small site-header__cta">
            Read today's devotion
            <span aria-hidden="true">→</span>
          </Link>

          <button
            type="button"
            className="nav-toggle"
            aria-label={menuOpen ? 'Close menu' : 'Open menu'}
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen((open) => !open)}
          >
            <span />
            <span />
            <span />
          </button>
        </div>
      </div>
    </header>

    {menuOpen && (
      <div className="mobile-menu__backdrop" onClick={() => setMenuOpen(false)} aria-hidden="true" />
    )}

    {menuOpen && (
      <div className="mobile-menu">
        <div className="mobile-menu__head">
          <span className="mobile-menu__title">Menu</span>
          <button
            type="button"
            className="mobile-menu__close"
            aria-label="Close menu"
            onClick={() => setMenuOpen(false)}
          >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
              <path d="M6 6l12 12M18 6L6 18" />
            </svg>
          </button>
        </div>
        <nav aria-label="Mobile navigation">
          {NAV.map((item) => (
            <NavLink key={item.to} to={item.to} end={item.to === '/devotions'} className="mobile-menu__link">
              {item.label}
            </NavLink>
          ))}
        </nav>
        <div className="mobile-menu__langs">
          {languages.map((item) => (
            <button
              key={item.code}
              type="button"
              className={item.code === language.code ? 'is-active' : ''}
              onClick={() => setLanguageCode(item.code)}
            >
              {item.native_name}
            </button>
          ))}
        </div>
        <Link to="/devotions/today" className="btn btn--gold btn--block">
          Read today's devotion <span aria-hidden="true">→</span>
        </Link>
      </div>
    )}
    </>
  );
}

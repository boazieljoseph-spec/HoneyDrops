import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { getToken, clearToken, adminApi, type AdminUser } from './adminApi';
import { AdminLogin } from './AdminLogin';
import { AdminDevotions } from './AdminDevotions';
import { AdminUploads } from './AdminUploads';
import { AdminBooks } from './AdminBooks';
import {
  AdminTypingBar,
  readTypingLanguage,
  saveTypingLanguage,
  useAdminTransliteration,
  type AdminTypingLang,
} from './AdminTyping';
import { DropMark } from '../components/Logo';

type Tab = 'devotions' | 'uploads' | 'books';

export function AdminApp() {
  const location = useLocation();
  const navigate = useNavigate();
  const isLogin = location.pathname === '/admin/login';

  const [user, setUser] = useState<AdminUser | null>(null);
  const [checking, setChecking] = useState(true);
  const [tab, setTab] = useState<Tab>('devotions');
  const [signingOut, setSigningOut] = useState(false);
  const [typingLang, setTypingLang] = useState<AdminTypingLang>(readTypingLanguage);

  useAdminTransliteration(typingLang, Boolean(user) && !isLogin);

  const changeTypingLang = (language: AdminTypingLang) => {
    setTypingLang(language);
    saveTypingLanguage(language);
  };

  useEffect(() => {
    const onUnauthorized = () => {
      setUser(null);
      navigate('/admin/login', { replace: true });
    };

    window.addEventListener('hd-admin-unauthorized', onUnauthorized);
    return () => window.removeEventListener('hd-admin-unauthorized', onUnauthorized);
  }, [navigate]);

  const userRef = useRef<AdminUser | null>(null);
  userRef.current = user;

  useEffect(() => {
    if (isLogin) {
      setChecking(false);

      if (userRef.current) {
        navigate('/admin', { replace: true });
      }

      return;
    }

    if (userRef.current) {
      setChecking(false);
      return;
    }

    if (!getToken()) {
      setChecking(false);
      navigate('/admin/login', { replace: true });
      return;
    }

    let active = true;
    setChecking(true);

    adminApi
      .me()
      .then((admin) => {
        if (active) setUser(admin);
      })
      .catch(() => {
        if (active) {
          setUser(null);
          navigate('/admin/login', { replace: true });
        }
      })
      .finally(() => {
        if (active) setChecking(false);
      });

    return () => {
      active = false;
    };
  }, [isLogin, navigate]);

  if (isLogin) {
    return (
      <AdminLogin
        onLoggedIn={(admin) => {
          setUser(admin);
          navigate('/admin', { replace: true });
        }}
      />
    );
  }

  if (checking && !user) {
    return (
      <div className="admin-login">
        <div className="admin-login__card admin-login__card--checking">
          <div className="spinner" aria-hidden="true" />
          <p>Checking your session…</p>
        </div>
      </div>
    );
  }

  if (!user) {
    return null;
  }

  const signOut = async () => {
    setSigningOut(true);

    try {
      await adminApi.logout();
    } catch {
      // The session is dropped on this device even when the server is unreachable.
    }

    clearToken();
    setUser(null);
    setSigningOut(false);
    navigate('/admin/login', { replace: true });
  };

  return (
    <div className="admin-shell">
      <header className="admin-header">
        <div className="admin-header__inner">
          <Link to="/admin" className="admin-header__brand">
            <DropMark size={34} />
            <span>
              <strong>Honey Drops</strong>
              <small>ADMIN PANEL</small>
            </span>
          </Link>

          <div className="admin-header__actions">
            <span className="admin-header__user">
              {user.name} · {user.email}
            </span>
            <Link to="/" className="btn btn--ghost btn--small">
              View site
            </Link>
            <button type="button" className="btn btn--outline btn--small" onClick={signOut} disabled={signingOut}>
              {signingOut ? 'Signing out…' : 'Sign out'}
            </button>
          </div>
        </div>
      </header>

      <AdminTypingBar language={typingLang} onChange={changeTypingLang} />

      <main className="admin-main">
        <div className="admin-main__intro">
          <p className="eyebrow eyebrow--gold">CONTENT STUDIO</p>
          <h1>Devotions, uploads and monthly books</h1>
          <p>
            Add or update a devotion by its published date, upload a monthly PDF / JSON file, or build the monthly PDF
            book for one language. Every save and import updates the public website at once.
          </p>
        </div>

        <div className="admin-tabs" role="tablist" aria-label="Admin sections">
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'devotions'}
            className={tab === 'devotions' ? 'is-active' : ''}
            onClick={() => setTab('devotions')}
          >
            Devotions by date
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'uploads'}
            className={tab === 'uploads' ? 'is-active' : ''}
            onClick={() => setTab('uploads')}
          >
            PDF / JSON upload
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'books'}
            className={tab === 'books' ? 'is-active' : ''}
            onClick={() => setTab('books')}
          >
            PDF book
          </button>
        </div>

        {tab === 'devotions' && <AdminDevotions />}
        {tab === 'uploads' && <AdminUploads />}
        {tab === 'books' && <AdminBooks />}
      </main>
    </div>
  );
}

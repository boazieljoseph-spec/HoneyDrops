import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { adminApi, storeToken, validationMessages, type AdminUser } from './adminApi';
import { DropMark } from '../components/Logo';

type Props = {
  onLoggedIn: (user: AdminUser) => void;
};

export function AdminLogin({ onLoggedIn }: Props) {
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setErrors([]);

    try {
      const response = await adminApi.login(email.trim(), password);
      storeToken(response.token, response.expires_in);
      onLoggedIn(response.user);
      navigate('/admin', { replace: true });
    } catch (error) {
      setErrors(validationMessages(error));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="admin-login">
      <div className="admin-login__card">
        <Link to="/" className="admin-login__brand">
          <DropMark size={44} />
          <span>
            <strong>Honey Drops</strong>
            <small>ADMIN PANEL</small>
          </span>
        </Link>
        <h1>Sign in to the admin panel</h1>
        <p className="admin-login__lead">Use your editor email and password. The sign-in stays valid for 60 minutes.</p>

        {errors.length > 0 && (
          <div className="admin-alert admin-alert--error" role="alert">
            {errors.map((message) => (
              <p key={message}>{message}</p>
            ))}
          </div>
        )}

        <form onSubmit={submit} className="admin-form">
          <label className="admin-field">
            <span>Email</span>
            <input
              type="email"
              value={email}
              required
              autoComplete="username"
              placeholder="editor@example.com"
              onChange={(event) => setEmail(event.target.value)}
            />
          </label>
          <label className="admin-field">
            <span>Password</span>
            <input
              type="password"
              value={password}
              required
              autoComplete="current-password"
              placeholder="Your password"
              onChange={(event) => setPassword(event.target.value)}
            />
          </label>
          <button type="submit" className="btn btn--gold btn--block" disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>
        </form>

        <Link to="/" className="admin-login__back">
          ← Back to the website
        </Link>
      </div>
    </div>
  );
}

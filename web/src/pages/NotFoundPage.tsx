import { Link } from 'react-router-dom';
import { DropMark } from '../components/Logo';
import { IconArrow } from '../components/icons';

export function NotFoundPage() {
  return (
    <div className="reader-state">
      <div className="container-narrow state-card">
        <DropMark size={46} />
        <p className="eyebrow">PAGE NOT FOUND</p>
        <h1>This page could not be found.</h1>
        <p>The link may be old, or the page may have moved. The devotions are all still here.</p>
        <div className="state-card__actions">
          <Link to="/" className="btn btn--dark">
            Go to the home page <IconArrow size={16} />
          </Link>
          <Link to="/devotions" className="btn btn--outline">
            Browse the archive
          </Link>
        </div>
      </div>
    </div>
  );
}

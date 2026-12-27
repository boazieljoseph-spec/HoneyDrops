import { Link } from 'react-router-dom';
import { Logo } from './Logo';

const PLAY_STORE = 'https://play.google.com/store/apps/details?id=org.app.android.honeydropsonline';

export function SiteFooter() {
  return (
    <footer className="site-footer">
      <div className="container site-footer__grid">
        <div className="site-footer__brand">
          <Logo tone="light" />
          <p>
            A daily devotion for every soul, from El-Shaddai Literature Ministries, Chennai. A short word, a verse to carry
            and a prayer to begin again.
          </p>
          <a className="play-badge" href={PLAY_STORE} target="_blank" rel="noreferrer">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M4 3.5v17l9.2-8.5L4 3.5z" fill="#f6c35c" />
              <path d="M4 3.5l11.8 6.6-2.6 2.4L4 3.5z" fill="#8fd18f" />
              <path d="M4 20.5l11.8-6.6-2.6-2.4L4 20.5z" fill="#f08a7a" />
              <path d="M15.8 10.1L19.5 12l-3.7 1.9-2.6-1.9 2.6-1.9z" fill="#f4cf85" />
            </svg>
            <span>
              <small>GET IT ON</small>
              Google Play
            </span>
          </a>
        </div>

        <div className="site-footer__col">
          <h3>Explore</h3>
          <Link to="/devotions/today">Today's Devotion</Link>
          <Link to="/devotions">Archive</Link>
          <Link to="/editors-desk">Editor's Desk</Link>
          <Link to="/downloads">Downloads</Link>
        </div>

        <div className="site-footer__col">
          <h3>Ministry</h3>
          <Link to="/support">Support Us</Link>
          <Link to="/contact">Contact Us</Link>
          <Link to="/privacy">Privacy Policy</Link>
          <a href={PLAY_STORE} target="_blank" rel="noreferrer">
            Mobile App
          </a>
        </div>

        <div className="site-footer__col site-footer__col--wide">
          <h3>Contact</h3>
          <p>
            The Editor, Honey Drops For Every Soul
            <br />
            #7, Aarthi Nagar, East Tambaram
            <br />
            Chennai – 600 059, Tamil Nadu, India
          </p>
          <p>
            <a href="tel:+919790762181">+91 97907 62181</a>
            <br />
            <a href="mailto:honeydrops.dailydevotion@gmail.com">honeydrops.dailydevotion@gmail.com</a>
          </p>
        </div>
      </div>

      <div className="container site-footer__bottom">
        <span>© 2026 El-Shaddai Literature Ministries. All rights reserved.</span>
        <span>Made with prayer in Chennai, India.</span>
      </div>
    </footer>
  );
}

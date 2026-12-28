import { Link } from 'react-router-dom';
import { assetUrl } from '../api';
import { Reveal } from '../parallax';
import { PageHero } from '../components/PageHero';
import { DropMark } from '../components/Logo';
import { IconArrow, IconHeart, IconMail, IconPhone } from '../components/icons';

const BANK = [
  ['Account name', 'El-Shaddai Literature Ministries Trust'],
  ['Bank name', 'Oriental Bank of Commerce'],
  ['Branch', 'Selaiyur'],
  ['Account number', '11131131000211'],
  ['IFSC code', 'ORBC 0101113'],
  ['Account type', 'Current account'],
];

export function SupportPage() {
  return (
    <>
      <PageHero eyebrow="SUPPORT THE MISSION" title="Keep a good thing" accent="growing.">
        <p>
          Honey Drops is free for every reader. Your support helps us share the Word in four languages, print copies for
          those who need them, and keep the devotion coming every morning.
        </p>
      </PageHero>

      <section className="section support-page">
        <div className="container support-layout">
          <div className="support-main">
            <Reveal>
              <div className="support-card support-card--story">
                <div className="support-card__icon">
                  <IconHeart size={20} />
                </div>
                <h2>Why we give it away</h2>
                <p>
                  Every morning, readers across the world open Honey Drops for a short devotion, a verse to carry and a
                  prayer to begin again. There is no subscription and no charge. The ministry depends on the prayers and
                  gifts of readers like you.
                </p>
                <p>
                  Your gift helps with printing monthly copies, translating devotions into Tamil, Telugu and Hindi, and
                  keeping the website and mobile app running.
                </p>
              </div>
            </Reveal>

            <Reveal delay={80}>
              <div className="support-card">
                <div className="support-card__icon">
                  <DropMark size={22} />
                </div>
                <h2>Give by NEFT or mobile transfer</h2>
                <p>
                  Please send the details of your NEFT or mobile transfer, along with the cause of remittance, to the office
                  cell <a href="tel:+919444456177">+91 94444 56177</a> or by email to{' '}
                  <a href="mailto:honeydrops.dailydevotion@gmail.com">honeydrops.dailydevotion@gmail.com</a>.
                </p>
                <dl className="bank-table">
                  {BANK.map(([label, value]) => (
                    <div key={label}>
                      <dt>{label}</dt>
                      <dd>{value}</dd>
                    </div>
                  ))}
                </dl>
              </div>
            </Reveal>

            <Reveal delay={140}>
              <div className="support-card support-card--soft">
                <h2>Our vision</h2>
                <p>
                  To propagate the love, mercy and compassion of our Lord Jesus Christ to all people through uncompromising
                  gospel; to edify believers in Christ through the Word of God and help them grow towards spiritual maturity.
                </p>
                <div className="support-card__actions">
                  <Link to="/contact" className="btn btn--dark">
                    Contact the office <IconArrow size={16} />
                  </Link>
                  <a href="mailto:honeydrops.dailydevotion@gmail.com" className="btn btn--outline">
                    <IconMail size={16} /> Email us
                  </a>
                </div>
              </div>
            </Reveal>
          </div>

          <aside className="support-visual">
            <Reveal delay={100}>
              <figure className="support-photo">
                <img src={assetUrl('/images/support-seedling.jpg')} alt="Hands holding a young seedling" loading="lazy" />
                <figcaption>
                  <span className="support-badge__icon">
                    <DropMark size={24} />
                  </span>
                  <span>
                    <small>DAILY SINCE 2019</small>
                    <strong>2,900+ devotions shared</strong>
                  </span>
                </figcaption>
              </figure>
            </Reveal>

            <div className="support-help">
              <h3>Need help giving?</h3>
              <p>
                Call the office cell <a href="tel:+919444456177">+91 94444 56177</a>. We are happy to help you give safely.
              </p>
              <a href="tel:+919444456177" className="btn btn--ghost btn--small">
                <IconPhone size={14} /> +91 94444 56177
              </a>
            </div>
          </aside>
        </div>
      </section>
    </>
  );
}

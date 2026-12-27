import { Reveal } from '../parallax';
import { PageHero } from '../components/PageHero';
import { IconMail, IconPhone, IconPin, IconHeart } from '../components/icons';

export function ContactPage() {
  return (
    <>
      <PageHero eyebrow="CONTACT US" title="We would love to" accent="hear from you.">
        <p>
          Dearly beloved, please send us your prayer requests. We will surely intercede with the Lord on your behalf.
        </p>
      </PageHero>

      <section className="section contact-section">
        <div className="container contact-layout">
          <Reveal>
            <div className="contact-card contact-card--wide">
              <span className="contact-card__icon">
                <IconPin size={20} />
              </span>
              <div>
                <h2>Visit or write to us</h2>
                <p className="contact-card__strong">
                  The Editor, Honey Drops For Every Soul
                  <br />
                  #7, Aarthi Nagar, East Tambaram
                  <br />
                  Chennai – 600 059, Tamil Nadu, India
                </p>
                <a
                  className="text-link"
                  href="https://www.google.com/maps/search/?api=1&query=Honey+Drops+For+Every+Soul+East+Tambaram+Chennai"
                  target="_blank"
                  rel="noreferrer"
                >
                  Open in Google Maps
                </a>
              </div>
            </div>
          </Reveal>

          <Reveal delay={80}>
            <div className="contact-card">
              <span className="contact-card__icon">
                <IconPhone size={20} />
              </span>
              <div>
                <h2>Call or WhatsApp</h2>
                <p className="contact-card__strong">
                  <a href="tel:+919790762181">+91 97907 62181</a>
                </p>
                <p>For giving by NEFT or mobile transfer, call the office cell on +91 94444 56177.</p>
              </div>
            </div>
          </Reveal>

          <Reveal delay={140}>
            <div className="contact-card">
              <span className="contact-card__icon">
                <IconMail size={20} />
              </span>
              <div>
                <h2>Email us</h2>
                <p className="contact-card__strong">
                  <a href="mailto:honeydrops.dailydevotion@gmail.com">honeydrops.dailydevotion@gmail.com</a>
                </p>
                <p>Send your prayer requests, questions or a note of encouragement. We read every message.</p>
              </div>
            </div>
          </Reveal>

          <Reveal delay={200}>
            <div className="contact-card contact-card--soft">
              <span className="contact-card__icon">
                <IconHeart size={20} />
              </span>
              <div>
                <h2>Prayer requests</h2>
                <p>
                  “The prayer of a righteous person is powerful and effective.” Share your burden with us by email or phone,
                  and our team will pray with you.
                </p>
                <div className="contact-card__actions">
                  <a href="mailto:honeydrops.dailydevotion@gmail.com?subject=Prayer%20request" className="btn btn--gold btn--small">
                    Send a prayer request
                  </a>
                </div>
              </div>
            </div>
          </Reveal>
        </div>
      </section>
    </>
  );
}

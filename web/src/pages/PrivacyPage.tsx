import { PageHero } from '../components/PageHero';
import { Reveal } from '../parallax';

const SECTIONS = [
  {
    title: 'Who we are',
    body: 'El-Shaddai Literature Ministries is a ministry with a mission to propagate the love, mercy and compassion of our Lord Jesus Christ to all people through the uncompromising gospel. We help believers grow towards spiritual maturity through the Word of God.',
  },
  {
    title: 'What we collect',
    body: 'We do not collect your name, email address or any personal information while you visit this website. Email addresses and prayer requests are received only when you choose to write to us or use the mobile app.',
  },
  {
    title: 'Cookies and browser storage',
    body: 'This website does not use advertising or tracking cookies. It saves only your chosen reading language in your browser so the site can open in that language next time. You can clear it at any time from your browser settings.',
  },
  {
    title: 'Links to other sites',
    body: 'Some pages link to other websites, such as Google Play. Those sites are not owned or operated by us. We advise you to read their privacy policies. We do not control and are not responsible for their content or practices.',
  },
  {
    title: 'Changes to this policy',
    body: 'We may update this policy from time to time. Please check this page for the current version. This version applies to the new Honey Drops website.',
  },
  {
    title: 'Contact us',
    body: 'If you have any question about this policy, write to The Editor, Honey Drops For Every Soul, #7 Aarthi Nagar, East Tambaram, Chennai – 600 059, or email honeydrops.dailydevotion@gmail.com.',
  },
];

export function PrivacyPage() {
  return (
    <>
      <PageHero eyebrow="PRIVACY POLICY" title="Your privacy," accent="respected.">
        <p>We keep things simple: this website does not collect personal information from you.</p>
      </PageHero>

      <section className="section legal-section">
        <div className="container-narrow legal-paper">
          {SECTIONS.map((section, index) => (
            <Reveal key={section.title} delay={index * 40}>
              <section className="legal-block">
                <h2>{section.title}</h2>
                <p>{section.body}</p>
              </section>
            </Reveal>
          ))}
          <p className="small-note">Last updated: 25 December 2026</p>
        </div>
      </section>
    </>
  );
}

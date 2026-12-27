import type { ReactNode } from 'react';

type PageHeroProps = {
  eyebrow?: string;
  title: string;
  accent?: string;
  children?: ReactNode;
};

export function PageHero({ eyebrow, title, accent, children }: PageHeroProps) {
  return (
    <section className="page-hero">
      <div className="page-hero__glow page-hero__glow--one" aria-hidden="true" />
      <div className="page-hero__glow page-hero__glow--two" aria-hidden="true" />
      <div className="container page-hero__inner">
        {eyebrow && <p className="eyebrow eyebrow--gold">{eyebrow}</p>}
        <h1 className="page-hero__title">
          {title}
          {accent && (
            <>
              {' '}
              <em>{accent}</em>
            </>
          )}
        </h1>
        {children && <div className="page-hero__lead">{children}</div>}
      </div>
    </section>
  );
}

import { assetUrl } from '../api';

type LogoProps = {
  tone?: 'light' | 'dark';
  compact?: boolean;
};

export function DropMark({ size = 38 }: { size?: number }) {
  return <img src={assetUrl('/images/honey-drops-mark.png')} width={size} height={size} alt="" aria-hidden="true" className="drop-mark" />;
}

export function Logo({ tone = 'light', compact = false }: LogoProps) {
  return (
    <span className={`logo logo--${tone} ${compact ? 'logo--compact' : ''}`}>
      <DropMark size={compact ? 34 : 40} />
      {!compact && (
        <span className="logo__text">
          <span className="logo__name">Honey Drops</span>
          <span className="logo__tag">For every soul</span>
        </span>
      )}
    </span>
  );
}

import { NavLink } from 'react-router-dom';

const TABS = [
  { to: '/', label: 'Home', icon: 'home' },
  { to: '/devotions/today', label: 'Today', icon: 'book' },
  { to: '/devotions', label: 'Archive', icon: 'calendar' },
  { to: '/downloads', label: 'Downloads', icon: 'download' },
];

function Icon({ name }: { name: string }) {
  const common = { width: 22, height: 22, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const };
  switch (name) {
    case 'home':
      return <svg {...common}><path d="M3 11l9-7 9 7" /><path d="M5 10v9a1 1 0 001 1h4v-5h4v5h4a1 1 0 001-1v-9" /></svg>;
    case 'book':
      return <svg {...common}><path d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z" /><path d="M8 7h8M8 11h8M8 15h5" /></svg>;
    case 'calendar':
      return <svg {...common}><rect x="3" y="4" width="18" height="17" rx="2" /><path d="M3 9h18M8 2v4M16 2v4" /></svg>;
    case 'download':
      return <svg {...common}><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" /></svg>;
    default:
      return <svg {...common}><circle cx="5" cy="12" r="1.5" fill="currentColor" /><circle cx="12" cy="12" r="1.5" fill="currentColor" /><circle cx="19" cy="12" r="1.5" fill="currentColor" /></svg>;
  }
}

export function BottomNav() {
  const openMenu = () => {
    window.dispatchEvent(new CustomEvent('honey:open-menu'));
  };

  return (
    <nav className="bottom-nav" aria-label="App navigation">
      {TABS.map((tab) => (
        <NavLink
          key={tab.to}
          to={tab.to}
          end={tab.to === '/'}
          className={({ isActive }) => `bottom-nav__item ${isActive ? 'is-active' : ''}`}
        >
          <Icon name={tab.icon} />
          <span>{tab.label}</span>
        </NavLink>
      ))}
      <button type="button" className="bottom-nav__item" onClick={openMenu} aria-label="Open menu">
        <Icon name="more" />
        <span>More</span>
      </button>
    </nav>
  );
}

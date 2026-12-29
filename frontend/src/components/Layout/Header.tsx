import { Link, useLocation, useMatch } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { cn } from 'cn';
import SpaceSwitch from './SpaceSwitch';

/** Three links, always visible. They stay on the team the user is looking at. */
export default function Header() {
  const { t } = useTranslation();
  const { pathname } = useLocation();
  const teamId = useMatch('/teams/:id/*')?.params.id;

  const isSettings = pathname.startsWith('/settings');
  const isHelp = pathname === '/help';
  const isSources = pathname.endsWith('/sources');
  const links = [
    {
      to: teamId ? `/teams/${teamId}` : '/digests',
      label: 'nav.reading',
      isCurrent: !isSettings && !isSources && !isHelp,
    },
    {
      to: teamId ? `/teams/${teamId}/sources` : '/sources',
      label: 'nav.sources',
      isCurrent: isSources,
    },
    { to: '/settings', label: 'nav.settings', isCurrent: isSettings },
  ];

  return (
    <header>
      <div className="flex items-center justify-between gap-3 border-b">
        <Link to="/digests" className="py-4 font-semibold">
          Signalist
        </Link>
        <nav aria-label={t('nav.main')} className="flex gap-1 sm:gap-3">
          {links.map(({ to, label, isCurrent }) => (
            <Link
              key={label}
              to={to}
              aria-current={isCurrent ? 'page' : undefined}
              className={cn(
                '-mb-px border-b-2 border-transparent px-2 py-4 text-sm',
                isCurrent
                  ? 'border-primary font-semibold'
                  : 'text-muted-foreground hover:text-foreground'
              )}
            >
              {t(label)}
            </Link>
          ))}
        </nav>
      </div>
      {!isSettings && !isHelp && <SpaceSwitch page={isSources ? '/sources' : ''} />}
    </header>
  );
}

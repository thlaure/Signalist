import { PlusIcon } from 'lucide-react';
import { NavLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useTeams } from '../../hooks/useTeams';

interface SpaceSwitchProps {
  /** What stays open when the user goes from one space to another. */
  page: '' | '/sources';
}

/** Goes from one's own emails and sources to those of a team. */
export default function SpaceSwitch({ page }: SpaceSwitchProps) {
  const { t } = useTranslation();
  const teams = useTeams();

  const spaces = [
    { to: page || '/digests', name: t('nav.me') },
    ...(teams.data ?? []).map(({ id, name }) => ({ to: `/teams/${id}${page}`, name })),
  ];

  return (
    <nav aria-label={t('nav.spaces')} className="flex flex-wrap gap-2 pt-4">
      {spaces.map(({ to, name }) => (
        <NavLink
          key={to}
          to={to}
          // The page of the members also belongs to its team.
          end={to === '/digests'}
          className="hover:bg-muted aria-[current=page]:border-primary aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground max-w-full truncate rounded-full border px-4 py-2 text-sm"
        >
          {name}
        </NavLink>
      ))}
      <NavLink
        to="/teams"
        end
        className="text-muted-foreground hover:bg-muted aria-[current=page]:border-primary aria-[current=page]:text-primary inline-flex items-center gap-1 rounded-full border border-dashed px-4 py-2 text-sm"
      >
        <PlusIcon aria-hidden className="size-4" />
        {t('nav.addTeam')}
      </NavLink>
    </nav>
  );
}

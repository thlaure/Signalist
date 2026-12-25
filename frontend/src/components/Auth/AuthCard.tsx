import type { ReactNode } from 'react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import PageTitle from '../Common/PageTitle';
import { setLocale } from '../../i18n';
import { toLocale } from '../../lib/locale';

interface AuthCardProps {
  title: string;
  help?: ReactNode;
  children: ReactNode;
}

/** Frame shared by every page that works signed out. */
export default function AuthCard({ title, help, children }: AuthCardProps) {
  const { i18n } = useTranslation();
  const otherLocale = toLocale(i18n.language) === 'fr' ? 'en' : 'fr';

  return (
    <Box
      component="main"
      sx={{
        minHeight: '100vh',
        display: 'flex',
        flexDirection: 'column',
        alignItems: 'center',
        justifyContent: 'center',
        gap: 2,
        px: 2,
        py: 3,
        bgcolor: 'background.default',
      }}
    >
      <PageTitle title={title} />
      <Card sx={{ width: '100%', maxWidth: 420 }} elevation={3}>
        <CardContent sx={{ p: { xs: 3, sm: 4 } }}>
          <Typography
            color="primary"
            fontWeight={700}
            textAlign="center"
            mb={1}
          >
            Signalist
          </Typography>
          <Typography variant="h4" component="h1" textAlign="center" mb={2}>
            {title}
          </Typography>
          {help && (
            <Typography color="text.secondary" textAlign="center" mb={3}>
              {help}
            </Typography>
          )}
          {children}
        </CardContent>
      </Card>
      <Button
        size="small"
        color="secondary"
        lang={otherLocale}
        onClick={() => void setLocale(otherLocale)}
      >
        {otherLocale === 'fr' ? 'Français' : 'English'}
      </Button>
    </Box>
  );
}

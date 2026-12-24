import { useState, type FormEvent } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Link from '@mui/material/Link';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useTranslation } from 'react-i18next';
import {
  useRecipe,
  type Recipe,
  type RecipeDraft,
  type RecipePreview,
} from '../../hooks/useRecipe';
import { errorMessage } from '../../lib/errors';

const MAX_WORDS = 300;

interface RecipeEditorProps {
  teamId?: string;
  canEdit?: boolean;
}

/** Say how the email should be, look at a trial, then keep it or drop it. */
export default function RecipeEditor({ teamId, canEdit = true }: RecipeEditorProps) {
  const { t } = useTranslation();
  const { state, tryWords, keep, discard, reset } = useRecipe(teamId);
  const [words, setWords] = useState('');
  const error = [state, tryWords, keep, discard, reset].find((it) => it.isError)?.error;

  if (!state.data) {
    return error ? <Alert severity="error">{errorMessage(error, t)}</Alert> : null;
  }

  const { recipe, draft } = state.data;

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault();
    tryWords.mutate(words.trim(), { onSuccess: () => setWords('') });
  };

  return (
    <Stack spacing={2}>
      {canEdit && (
        <Typography color="text.secondary">
          {t(teamId ? 'recipe.teamHelp' : 'recipe.help')}
        </Typography>
      )}
      {recipe && (
        <CurrentRecipe
          recipe={recipe}
          label={t(teamId ? 'recipe.teamCurrent' : 'recipe.current', {
            words: recipe.words,
          })}
          isResetting={reset.isPending}
          onReset={canEdit ? () => reset.mutate() : undefined}
        />
      )}
      {!recipe && !canEdit && <Typography>{t('recipe.teamNone')}</Typography>}
      {error && <Alert severity="error">{errorMessage(error, t)}</Alert>}
      {canEdit && draft && (
        <Draft
          draft={draft}
          isBusy={keep.isPending || discard.isPending}
          onKeep={() => keep.mutate()}
          onDiscard={() => discard.mutate()}
        />
      )}
      {canEdit && draft?.status !== 'pending' && (
        <Stack component="form" onSubmit={handleSubmit} spacing={2} alignItems="flex-start">
          <TextField
            fullWidth
            multiline
            required
            label={t('recipe.words')}
            helperText={t('recipe.example')}
            value={words}
            onChange={(event) => setWords(event.target.value)}
            slotProps={{ htmlInput: { maxLength: MAX_WORDS } }}
          />
          <Button
            type="submit"
            variant={draft?.status === 'ready' ? 'outlined' : 'contained'}
            disabled={!words.trim()}
            loading={tryWords.isPending}
          >
            {t('recipe.try')}
          </Button>
        </Stack>
      )}
    </Stack>
  );
}

interface CurrentRecipeProps {
  recipe: Recipe;
  label: string;
  isResetting: boolean;
  onReset?: () => void;
}

function CurrentRecipe({ recipe, label, isResetting, onReset }: CurrentRecipeProps) {
  const { t } = useTranslation();

  return (
    <Box>
      <Typography sx={{ overflowWrap: 'anywhere' }}>{label}</Typography>
      <Settings recipe={recipe} />
      {onReset && (
        <Button onClick={onReset} loading={isResetting}>
          {t('recipe.reset')}
        </Button>
      )}
    </Box>
  );
}

function Settings({ recipe }: { recipe: Recipe }) {
  const { t } = useTranslation();
  const { maxArticles, avoid, prefer, style } = recipe;
  const settings = [
    maxArticles !== null && t('recipe.max', { count: maxArticles }),
    avoid.length > 0 && t('recipe.avoid', { topics: avoid.join(', ') }),
    prefer.length > 0 && t('recipe.prefer', { topics: prefer.join(', ') }),
    style !== 'normal' && t(`recipe.${style}`),
  ].filter((setting) => setting !== false);

  return (
    <Box component="ul" sx={{ my: 1, pl: 3, overflowWrap: 'anywhere' }}>
      {settings.map((setting) => (
        <li key={setting}>{setting}</li>
      ))}
    </Box>
  );
}

interface DraftProps {
  draft: RecipeDraft;
  isBusy: boolean;
  onKeep: () => void;
  onDiscard: () => void;
}

function Draft({ draft, isBusy, onKeep, onDiscard }: DraftProps) {
  const { t } = useTranslation();

  if (draft.status === 'pending') {
    return (
      <Alert severity="info" role="status">
        {t('recipe.trying')}
      </Alert>
    );
  }

  if (draft.status !== 'ready') {
    const isFailed = draft.status === 'failed';

    return (
      <Alert severity={isFailed ? 'error' : 'warning'} role="status">
        {t(isFailed ? 'recipe.failed' : 'recipe.notUnderstood')}
      </Alert>
    );
  }

  return (
    <Box
      role="status"
      sx={{ border: 1, borderColor: 'primary.main', borderRadius: 1, p: 2 }}
    >
      <Typography component="h3" fontWeight={600} sx={{ overflowWrap: 'anywhere' }}>
        {t('recipe.understood', { words: draft.words })}
      </Typography>
      <Settings recipe={draft.recipe} />
      <Typography variant="body2" color="text.secondary">
        {t('recipe.checkHint')}
      </Typography>
      <Preview preview={draft.preview} />
      <Stack direction="row" spacing={1} mt={2}>
        <Button variant="contained" onClick={onKeep} disabled={isBusy}>
          {t('recipe.keep')}
        </Button>
        <Button onClick={onDiscard} disabled={isBusy}>
          {t('recipe.discard')}
        </Button>
      </Stack>
    </Box>
  );
}

function Preview({ preview: { items, leftOut } }: { preview: RecipePreview }) {
  const { t } = useTranslation();

  return (
    <>
      <Typography component="h3" fontWeight={600} mt={2}>
        {t(items.length > 0 ? 'recipe.preview' : 'recipe.previewEmpty')}
      </Typography>
      {items.length > 0 && (
        <Typography variant="body2" color="text.secondary">
          {t('recipe.previewHelp')}
        </Typography>
      )}
      <Box component="ol" sx={{ my: 1, pl: 3, overflowWrap: 'anywhere' }}>
        {items.map((item) => (
          <Box component="li" key={item.url} sx={{ mb: 1 }}>
            <Link href={item.url} target="_blank" rel="noopener noreferrer">
              {item.title}
            </Link>{' '}
            <Typography component="span" variant="body2" color="text.secondary">
              {item.source}
            </Typography>
            {item.summary && <Typography variant="body2">{item.summary}</Typography>}
          </Box>
        ))}
      </Box>
      {leftOut.length > 0 && (
        <details>
          <summary>{t('recipe.leftOut', { count: leftOut.length })}</summary>
          <Box component="ul" sx={{ my: 1, pl: 3, overflowWrap: 'anywhere' }}>
            {leftOut.map((title, index) => (
              <li key={`${index}-${title}`}>{title}</li>
            ))}
          </Box>
        </details>
      )}
    </>
  );
}

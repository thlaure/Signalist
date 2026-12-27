import { screen } from '@testing-library/react';
import { Route, Routes } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { makeDigest, mockGet, problem, renderPage } from '../test/app';
import DigestPage from './DigestPage';

function renderDigest() {
  renderPage(
    <Routes>
      <Route path="/digests/:id" element={<DigestPage />} />
    </Routes>,
    '/digests/digest-1'
  );
}

describe('DigestPage', () => {
  it('shows a readable title, the articles and the AI notice', async () => {
    mockGet({ '/digests/digest-1': makeDigest() });
    renderDigest();

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: 'Your email of Monday, December 21, 2026',
      })
    ).toBeInTheDocument();
    expect(screen.getByText(/summarized by an AI that can be wrong/)).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: /A new library opens/ })
    ).toHaveAttribute('href', 'https://example.com/library');
  });

  it('explains a digest that does not exist', async () => {
    mockGet({ '/digests/digest-1': problem('http-error', 404) });
    renderDigest();

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'We could not find this email.'
    );
  });
});

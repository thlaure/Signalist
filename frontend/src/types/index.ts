// Pagination

export interface PaginatedArticles {
  items: Article[];
  total: number;
  page: number;
  limit: number;
  pages: number;
}

// API Response Types

export interface Category {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  color: string | null;
  position: number;
  createdAt: string;
  updatedAt: string;
}

export interface Feed {
  id: string;
  title: string;
  url: string;
  status: 'active' | 'paused' | 'error';
  lastError: string | null;
  lastFetchedAt: string | null;
  categoryId: string;
  categoryName: string;
  createdAt: string;
  updatedAt: string;
}

export interface Article {
  id: string;
  title: string;
  url: string;
  summary: string | null;
  aiSummary?: string | null;
  tags?: string[];
  content: string | null;
  author: string | null;
  imageUrl: string | null;
  isRead: boolean;
  publishedAt: string | null;
  createdAt: string;
  feedId: string;
  feedTitle: string;
  categoryId: string;
  categoryName: string;
  categoryColor: string | null;
}

export interface Bookmark {
  id: string;
  notes: string | null;
  createdAt: string;
  articleId: string;
  articleTitle: string;
  articleUrl: string;
  feedId: string;
  feedTitle: string;
  categoryId: string;
  categoryName: string;
}

// Auth Types

export interface LoginInput {
  email: string;
  password: string;
}

export interface LoginResponse {
  token: string;
  expiresIn: number;
}

export interface RegisterInput {
  email: string;
  password: string;
  locale?: 'en' | 'fr';
}

export interface RegisterResponse {
  id: string;
}

export interface VerifyEmailInput {
  userId: string;
  email: string;
  expiresAt: number;
  signature: string;
}

export interface VerifyEmailResponse {
  verified: boolean;
}

export interface ResendVerificationInput {
  email: string;
}

export interface ResendVerificationResponse {
  sent: boolean;
}

export interface ForgotPasswordInput {
  email: string;
}

export interface ResetPasswordInput {
  userId: string;
  expiresAt: number;
  signature: string;
  password: string;
}

export interface UnsubscribeInput {
  userId: string;
  signature: string;
}

// Input Types

export interface CreateCategoryInput {
  name: string;
  slug: string;
  description?: string;
  color?: string;
  position?: number;
}

export interface UpdateCategoryInput {
  name: string;
  slug: string;
  description?: string;
  color?: string;
  position?: number;
}

export interface AddFeedInput {
  url: string;
  categoryId: string;
  title?: string;
}

export interface UpdateFeedInput {
  title: string;
  categoryId: string;
  status: 'active' | 'paused' | 'error';
}

export interface CreateBookmarkInput {
  articleId: string;
  notes?: string;
}

// RFC 7807 Problem Details

export interface ProblemDetails {
  type: string;
  title: string;
  status: number;
  detail: string;
  instance?: string;
  errors?: Array<{
    field: string;
    message: string;
  }>;
}


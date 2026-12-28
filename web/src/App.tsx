import { useEffect, type ReactNode } from 'react';
import { BrowserRouter, Route, Routes, useLocation } from 'react-router-dom';
import { LanguageProvider } from './language';
import { SiteHeader } from './components/SiteHeader';
import { SiteFooter } from './components/SiteFooter';
import { BottomNav } from './components/BottomNav';
import { HomePage } from './pages/HomePage';
import { ArchivePage } from './pages/ArchivePage';
import { ReaderPage } from './pages/ReaderPage';
import { EditorsDeskPage } from './pages/EditorsDeskPage';
import { DownloadsPage } from './pages/DownloadsPage';
import { SupportPage } from './pages/SupportPage';
import { ContactPage } from './pages/ContactPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { AdminApp } from './admin/AdminApp';

function ScrollToTop() {
  const { pathname } = useLocation();

  useEffect(() => {
    window.scrollTo({ top: 0 });
  }, [pathname]);

  return null;
}

function PublicLayout({ children }: { children: ReactNode }) {
  const location = useLocation();

  return (
    <>
      <SiteHeader />
      <main className="app-main">
        <div key={location.pathname} className="page-transition">
          {children}
        </div>
      </main>
      <SiteFooter />
      <BottomNav />
    </>
  );
}

const runtimeBase = (
  (typeof window !== 'undefined' && (window as unknown as { __HD_BASE__?: string }).__HD_BASE__) ||
  ''
).replace(/\/+$/, '');

export default function App() {
  return (
    <BrowserRouter basename={runtimeBase || undefined}>
      <LanguageProvider>
        <ScrollToTop />
        <Routes>
          <Route path="/admin/*" element={<AdminApp />} />
          <Route
            path="/"
            element={
              <PublicLayout>
                <HomePage />
              </PublicLayout>
            }
          />
          <Route
            path="/devotions"
            element={
              <PublicLayout>
                <ArchivePage />
              </PublicLayout>
            }
          />
          <Route
            path="/devotions/today"
            element={
              <PublicLayout>
                <ReaderPage />
              </PublicLayout>
            }
          />
          <Route
            path="/devotions/:date"
            element={
              <PublicLayout>
                <ReaderPage />
              </PublicLayout>
            }
          />
          <Route
            path="/editors-desk"
            element={
              <PublicLayout>
                <EditorsDeskPage />
              </PublicLayout>
            }
          />
          <Route
            path="/downloads"
            element={
              <PublicLayout>
                <DownloadsPage />
              </PublicLayout>
            }
          />
          <Route
            path="/support"
            element={
              <PublicLayout>
                <SupportPage />
              </PublicLayout>
            }
          />
          <Route
            path="/contact"
            element={
              <PublicLayout>
                <ContactPage />
              </PublicLayout>
            }
          />
          <Route
            path="/privacy"
            element={
              <PublicLayout>
                <PrivacyPage />
              </PublicLayout>
            }
          />
          <Route
            path="*"
            element={
              <PublicLayout>
                <NotFoundPage />
              </PublicLayout>
            }
          />
        </Routes>
      </LanguageProvider>
    </BrowserRouter>
  );
}

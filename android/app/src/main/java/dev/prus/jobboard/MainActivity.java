package dev.prus.jobboard;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.view.View;
import android.view.Window;
import android.view.WindowInsets;
import android.webkit.CookieManager;
import android.webkit.SafeBrowsingResponse;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.Toast;

import androidx.activity.ComponentActivity;
import androidx.activity.OnBackPressedCallback;

public final class MainActivity extends ComponentActivity {
    private static final String APP_ORIGIN = "https://jobboard.prus.dev";
    private static final String START_URL = APP_ORIGIN + "/";
    private static final String EUROPE_ACTION = "dev.prus.jobboard.action.JOBS_IN_EUROPE";
    private static final String LOCATIONS_ACTION = "dev.prus.jobboard.action.JOB_LOCATIONS";
    private static final int FILE_PICKER_REQUEST = 1401;

    private WebView webView;
    private ValueCallback<Uri[]> filePickerCallback;
    private boolean checkingDialog;
    private final OnBackPressedCallback webHistory = new OnBackPressedCallback(false) {
        @Override
        public void handleOnBackPressed() {
            if (checkingDialog) return;
            String page = webView.getUrl();
            if (page == null || !isAppUrl(Uri.parse(page))) {
                navigateBack();
                return;
            }

            // Give the topmost Vue dialog the same cancellation path as Escape.
            checkingDialog = true;
            webView.evaluateJavascript("""
                (() => {
                    const dialogs = document.querySelectorAll('dialog.ui-dialog[open]');
                    const active = dialogs[dialogs.length - 1];
                    if (!active) return false;
                    if (active.getAttribute('aria-busy') === 'true') return true;
                    active.dispatchEvent(new Event('cancel', { cancelable: true }));
                    return true;
                })()
                """, handled -> {
                checkingDialog = false;
                if (isDestroyed() || isFinishing() || !page.equals(webView.getUrl())) return;
                if (!"true".equals(handled)) navigateBack();
            });
        }

        private void navigateBack() {
            if (webView.canGoBack()) {
                webView.goBack();
                return;
            }
            // Delegate the root gesture without invoking this callback recursively.
            setEnabled(false);
            try {
                getOnBackPressedDispatcher().onBackPressed();
            } finally {
                if (!isFinishing() && !isDestroyed()) updateBackHandler(webView);
            }
        }
    };

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        configureSystemBars();

        FrameLayout root = new FrameLayout(this);
        webView = new WebView(this);
        getOnBackPressedDispatcher().addCallback(this, webHistory);
        webView.setOverScrollMode(View.OVER_SCROLL_NEVER);
        webView.setBackgroundColor(Color.WHITE);
        webView.setAccessibilityPaneTitle(getString(R.string.app_name));

        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setSupportMultipleWindows(false);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(true);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setSafeBrowsingEnabled(true);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(webView, false);

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public void doUpdateVisitedHistory(WebView view, String url, boolean isReload) {
                updateBackHandler(view);
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                updateBackHandler(view);
            }

            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri target = request.getUrl();
                if (isAppUrl(target)) return false;
                openExternal(target);
                return true;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    Toast.makeText(MainActivity.this, R.string.connection_error, Toast.LENGTH_SHORT).show();
                }
            }

            @Override
            public void onSafeBrowsingHit(WebView view, WebResourceRequest request, int threatType, SafeBrowsingResponse response) {
                response.backToSafety(true);
            }
        });

        webView.setDownloadListener((url, agent, disposition, mime, size) -> {
            Uri download = Uri.parse(url);
            if (isAppUrl(download) && "/mobile-app/download".equals(download.getPath())) {
                openExternal(download);
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (filePickerCallback != null) filePickerCallback.onReceiveValue(null);
                filePickerCallback = callback;
                try {
                    startActivityForResult(params.createIntent(), FILE_PICKER_REQUEST);
                    return true;
                } catch (ActivityNotFoundException exception) {
                    filePickerCallback = null;
                    callback.onReceiveValue(null);
                    return false;
                }
            }
        });

        root.addView(webView, new FrameLayout.LayoutParams(
            FrameLayout.LayoutParams.MATCH_PARENT,
            FrameLayout.LayoutParams.MATCH_PARENT
        ));
        root.setOnApplyWindowInsetsListener((view, insets) -> {
            if (android.os.Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets safe = insets.getInsets(WindowInsets.Type.systemBars()
                    | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                view.setPadding(safe.left, safe.top, safe.right, safe.bottom);
                return WindowInsets.CONSUMED;
            }
            return insets;
        });
        setContentView(root);

        if (savedInstanceState == null || webView.restoreState(savedInstanceState) == null) {
            String shortcut = shortcutUrl(getIntent());
            webView.loadUrl(shortcut != null ? shortcut : START_URL);
        } else {
            updateBackHandler(webView);
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String shortcut = shortcutUrl(intent);
        if (shortcut != null && !shortcut.equals(webView.getUrl())) webView.loadUrl(shortcut);
    }

    // Only fixed launcher destinations may open inside the portal.
    private static String shortcutUrl(Intent intent) {
        if (EUROPE_ACTION.equals(intent.getAction())) return APP_ORIGIN + "/jobs-in-europe";
        if (LOCATIONS_ACTION.equals(intent.getAction())) return APP_ORIGIN + "/job-locations";
        return null;
    }

    private void configureSystemBars() {
        Window window = getWindow();
        window.setStatusBarColor(Color.WHITE);
        window.setNavigationBarColor(Color.WHITE);
        window.getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR | View.SYSTEM_UI_FLAG_LIGHT_NAVIGATION_BAR);
        if (android.os.Build.VERSION.SDK_INT >= 30) window.setDecorFitsSystemWindows(false);
    }

    private boolean isAppUrl(Uri uri) {
        return "https".equalsIgnoreCase(uri.getScheme())
            && "jobboard.prus.dev".equalsIgnoreCase(uri.getHost())
            && (uri.getPort() == -1 || uri.getPort() == 443);
    }

    private void openExternal(Uri uri) {
        String scheme = uri.getScheme();
        if (!"https".equalsIgnoreCase(scheme) && !"http".equalsIgnoreCase(scheme)
            && !"mailto".equalsIgnoreCase(scheme) && !"tel".equalsIgnoreCase(scheme)) return;
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
        } catch (ActivityNotFoundException ignored) {
            Toast.makeText(this, R.string.external_link_unavailable, Toast.LENGTH_SHORT).show();
        }
    }

    // Vue can open a modal even before the first history entry is added.
    private void updateBackHandler(WebView view) {
        String page = view.getUrl();
        webHistory.setEnabled(view.canGoBack() || (page != null && isAppUrl(Uri.parse(page))));
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != FILE_PICKER_REQUEST || filePickerCallback == null) return;
        Uri[] results = resultCode == RESULT_OK && data != null && data.getData() != null
            ? new Uri[] { data.getData() }
            : null;
        filePickerCallback.onReceiveValue(results);
        filePickerCallback = null;
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        if (webView != null) webView.saveState(outState);
        super.onSaveInstanceState(outState);
    }

    @Override
    protected void onDestroy() {
        if (filePickerCallback != null) filePickerCallback.onReceiveValue(null);
        if (webView != null) {
            webView.stopLoading();
            webView.loadUrl("about:blank");
            webView.removeAllViews();
            webView.destroy();
        }
        super.onDestroy();
    }
}

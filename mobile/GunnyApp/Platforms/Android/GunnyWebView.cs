using Android.Content;
using Android.Views;
using Android.Views.InputMethods;
using Microsoft.Maui.Handlers;
using Microsoft.Maui.Platform;
using AWebView = Android.Webkit.WebView;

namespace GunnyApp;

/// <summary>The WebView handler of the app: makes a <see cref="GunnyWebView"/> (same setup as MAUI's own).</summary>
public class GunnyWebViewHandler : WebViewHandler
{
    protected override AWebView CreatePlatformView()
    {
        GunnyWebView view = new GunnyWebView(this, Context!)
        {
            LayoutParameters = new ViewGroup.LayoutParams(ViewGroup.LayoutParams.MatchParent, ViewGroup.LayoutParams.MatchParent),
        };
        view.Settings.JavaScriptEnabled = true;
        view.Settings.DomStorageEnabled = true;
        view.Settings.SetSupportMultipleWindows(true);
        return view;
    }
}

/// <summary>
/// The phone keyboard opens only on the login page (index.htm). In the game (loading.htm) a touch on Ruffle
/// would pop it over the screen: there the WebView offers no text input, so Android never shows it.
/// </summary>
public class GunnyWebView : MauiWebView
{
    public GunnyWebView(WebViewHandler handler, Context context) : base(handler, context)
    {
    }

    /// <summary>True on the login page: the site root or index.htm (also before any page is loaded).</summary>
    public static bool KeyboardAllowed(string? url)
    {
        if (string.IsNullOrEmpty(url) || !Uri.TryCreate(url, UriKind.Absolute, out Uri? uri))
        {
            return true;
        }
        string path = uri.AbsolutePath;
        return path == "/"
            || path.EndsWith("/index.htm", StringComparison.OrdinalIgnoreCase)
            || path.EndsWith("/index.html", StringComparison.OrdinalIgnoreCase);
    }

    public override IInputConnection? OnCreateInputConnection(EditorInfo? outAttrs)
    {
        return KeyboardAllowed(Url) ? base.OnCreateInputConnection(outAttrs) : null;
    }

    // a view that is no text editor gets no keyboard from Android, whatever the page asks
    public override bool OnCheckIsTextEditor()
    {
        return KeyboardAllowed(Url) && base.OnCheckIsTextEditor();
    }

    /// <summary>After a navigation: closes the keyboard left open from the login page when the new page allows none.</summary>
    public void UpdateKeyboard()
    {
        if (KeyboardAllowed(Url))
        {
            return;
        }
        InputMethodManager? imm = Context?.GetSystemService(Context.InputMethodService) as InputMethodManager;
        imm?.HideSoftInputFromWindow(WindowToken, HideSoftInputFlags.None);
        imm?.RestartInput(this);  // asks OnCreateInputConnection again, which now gives none
    }

    [System.Diagnostics.Conditional("DEBUG")]
    public static void SelfCheck()
    {
        System.Diagnostics.Debug.Assert(KeyboardAllowed(null));
        System.Diagnostics.Debug.Assert(KeyboardAllowed("http://host:16200/"));
        System.Diagnostics.Debug.Assert(KeyboardAllowed("http://host:16200/Index.htm?x=1"));
        System.Diagnostics.Debug.Assert(!KeyboardAllowed("http://host:16200/loading.htm"));
        System.Diagnostics.Debug.Assert(!KeyboardAllowed("http://host:16200/playgame.aspx?user=a"));
    }
}

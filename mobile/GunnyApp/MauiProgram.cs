using Microsoft.Maui.Handlers;

namespace GunnyApp;

public static class MauiProgram
{
    public static MauiApp CreateMauiApp()
    {
        MauiAppBuilder builder = MauiApp.CreateBuilder();
        builder.UseMauiApp<App>();
#if ANDROID
        // phone keyboard only on the login page (Platforms/Android/GunnyWebView.cs)
        builder.ConfigureMauiHandlers(h => h.AddHandler<WebView, GunnyWebViewHandler>());
        GunnyWebView.SelfCheck();
#endif

        // WebView for the game: JavaScript, storage and cookies (the website login), sound without a tap,
        // http pages, no page zoom or scrolling (the game is fitted to the screen by overlay.js).
        WebViewHandler.Mapper.AppendToMapping("Gunny", (handler, view) =>
        {
#if ANDROID
            Android.Webkit.WebSettings s = handler.PlatformView.Settings;
            s.JavaScriptEnabled = true;
            s.DomStorageEnabled = true;
            s.DatabaseEnabled = true;
            s.MediaPlaybackRequiresUserGesture = false;
            s.MixedContentMode = Android.Webkit.MixedContentHandling.AlwaysAllow;
            s.UseWideViewPort = true;
            s.LoadWithOverviewMode = true;
            s.SetSupportZoom(false);
            s.BuiltInZoomControls = false;
            s.DisplayZoomControls = false;
            s.CacheMode = Android.Webkit.CacheModes.Default;
            Android.Webkit.CookieManager.Instance?.SetAcceptCookie(true);
            Android.Webkit.CookieManager.Instance?.SetAcceptThirdPartyCookies(handler.PlatformView, true);
            handler.PlatformView.VerticalScrollBarEnabled = false;
            handler.PlatformView.HorizontalScrollBarEnabled = false;
#elif IOS
            UIKit.UIScrollView scroll = handler.PlatformView.ScrollView;
            scroll.ScrollEnabled = false;
            scroll.Bounces = false;
            scroll.MinimumZoomScale = 1;
            scroll.MaximumZoomScale = 1;
            scroll.ContentInsetAdjustmentBehavior = UIKit.UIScrollViewContentInsetAdjustmentBehavior.Never;
#endif
        });

        return builder.Build();
    }
}

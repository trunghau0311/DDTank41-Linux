using System.Text;
using Microsoft.Maui.Controls.Shapes;

namespace GunnyApp;

/// <summary>
/// The game: the Gunny website in a full-screen WebView (the game runs in Ruffle there), with the
/// on-screen keys of overlay.js injected into each page, and a ⚙ button for the menu.
/// </summary>
public class GamePage : ContentPage
{
    private readonly WebView web;
    private readonly CheckBox keysBox;   // switch of the on-screen keys, top left next to ⚙
    private bool clearHistory;           // drop the back list once the home page has loaded (after "Xóa lịch sử")
    private readonly IDispatcherTimer timer;
    private string? overlay;      // overlay.js
    private string? loadedUrl;    // the website address the WebView was opened with
    private bool injecting;

    public GamePage()
    {
        NavigationPage.SetHasNavigationBar(this, false);
        BackgroundColor = Colors.Black;
        Padding = 0;

        web = new WebView { BackgroundColor = Colors.Black };
        web.Navigated += async (_, _) =>
        {
#if ANDROID
            if (web.Handler?.PlatformView is GunnyWebView view)
            {
                view.UpdateKeyboard();
                if (clearHistory)
                {
                    clearHistory = false;
                    view.ClearHistory();
                }
            }
#endif
            await InjectAsync(force: true);
        };

        Button menu = new Button
        {
            Text = "⚙",
            FontSize = 20,
            WidthRequest = 42,
            HeightRequest = 42,
            CornerRadius = 21,
            Padding = 0,
            Margin = new Thickness(6),
            BackgroundColor = Color.FromRgba(0, 0, 0, 0.45),
            TextColor = Colors.White,
            BorderColor = Color.FromRgba(255, 255, 255, 0.5),
            BorderWidth = 1,
            HorizontalOptions = LayoutOptions.Start,
            VerticalOptions = LayoutOptions.Start,
        };
        menu.Clicked += async (_, _) => await ShowMenuAsync();

        keysBox = new CheckBox { Color = Colors.White, IsChecked = AppSettings.ShowControls, VerticalOptions = LayoutOptions.Center };
        keysBox.CheckedChanged += async (_, e) =>
        {
            if (e.Value == AppSettings.ShowControls)
            {
                return;
            }
            AppSettings.ShowControls = e.Value;
            await InjectAsync(force: true);
        };
        Label keysLabel = new Label { Text = "Phím bấm", TextColor = Colors.White, FontSize = 14, VerticalOptions = LayoutOptions.Center };
        TapGestureRecognizer tap = new TapGestureRecognizer();
        tap.Tapped += (_, _) => keysBox.IsChecked = !keysBox.IsChecked;  // the label toggles too
        keysLabel.GestureRecognizers.Add(tap);
        Border keysBar = new Border
        {
            StrokeShape = new RoundRectangle { CornerRadius = 16 },
            Stroke = Color.FromRgba(255, 255, 255, 0.5),
            StrokeThickness = 1,
            BackgroundColor = Color.FromRgba(0, 0, 0, 0.45),
            Padding = new Thickness(2, 0, 12, 0),
            Margin = new Thickness(54, 9, 0, 0),  // right of ⚙: the 1-8 keys fill the top right
            HeightRequest = 36,
            HorizontalOptions = LayoutOptions.Start,
            VerticalOptions = LayoutOptions.Start,
            Content = new HorizontalStackLayout
            {
                keysBox,
                keysLabel,
            },
        };

        Content = new Grid { Children = { web, menu, keysBar } };

        // the keys are injected again when a page has none (pages loaded by the site's scripts, frames)
        timer = Dispatcher.CreateTimer();
        timer.Interval = TimeSpan.FromSeconds(2);
        timer.Tick += async (_, _) => await InjectAsync(force: false);
    }

    protected override async void OnAppearing()
    {
        base.OnAppearing();
        keysBox.IsChecked = AppSettings.ShowControls;  // the settings page may have changed it
        if (!AppSettings.Configured)
        {
            await Navigation.PushAsync(new SettingsPage(firstRun: true));
            return;
        }
        if (loadedUrl != AppSettings.Url)
        {
            OpenHome();
        }
        else
        {
            await InjectAsync(force: true);  // settings may have changed
        }
        timer.Start();
    }

    protected override void OnDisappearing()
    {
        base.OnDisappearing();
        timer.Stop();
    }

    protected override bool OnBackButtonPressed()
    {
        if (web.CanGoBack)
        {
            web.GoBack();
            return true;
        }
        _ = ShowMenuAsync();
        return true;
    }

    private void OpenHome()
    {
        loadedUrl = AppSettings.Url;
        web.Source = new UrlWebViewSource { Url = loadedUrl };
    }

    private async Task ShowMenuAsync()
    {
        const string settings = "Cài đặt", reload = "Tải lại game", home = "Về trang đăng nhập", clear = "Xóa lịch sử";
        string keys = AppSettings.ShowControls ? "Ẩn phím bấm" : "Hiện phím bấm";
        string? choice = await DisplayActionSheet("Gunny Ver " + AppInfo.Current.VersionString, "Đóng", null,
            keys, reload, home, clear, settings);
        if (choice == keys)
        {
            keysBox.IsChecked = !AppSettings.ShowControls;  // CheckedChanged saves it and updates the page
        }
        else if (choice == clear)
        {
            await ClearHistoryAsync();
        }
        else if (choice == reload)
        {
            web.Reload();
        }
        else if (choice == home)
        {
            OpenHome();
        }
        else if (choice == settings)
        {
            await Navigation.PushAsync(new SettingsPage(firstRun: false));
        }
    }

    /// <summary>
    /// Clears what the WebView kept of the website: back list, cache, cookies (the login), local storage and
    /// typed form entries, then opens the login page again. The app's own settings are kept.
    /// </summary>
    private async Task ClearHistoryAsync()
    {
        if (!await DisplayAlert("Xóa lịch sử",
            "Xóa lịch sử, bộ nhớ đệm và thông tin đăng nhập đã lưu của trang game? Bạn sẽ phải đăng nhập lại.",
            "Xóa", "Hủy"))
        {
            return;
        }
#if ANDROID
        if (web.Handler?.PlatformView is Android.Webkit.WebView view)
        {
            view.ClearCache(true);
            view.ClearFormData();
        }
        Android.Webkit.CookieManager.Instance?.RemoveAllCookies(null);
        Android.Webkit.CookieManager.Instance?.Flush();
        Android.Webkit.WebStorage.Instance?.DeleteAllData();
#elif IOS
        await WebKit.WKWebsiteDataStore.DefaultDataStore.RemoveDataOfTypesAsync(
            WebKit.WKWebsiteDataStore.AllWebsiteDataTypes, Foundation.NSDate.DistantPast);
#endif
        clearHistory = true;
        OpenHome();
    }

    /// <summary>
    /// Runs overlay.js in the page with the current settings (force), or only when the page has no keys yet.
    /// The script goes in base64, so no quote, newline or Vietnamese letter of it can break the call.
    /// </summary>
    private async Task InjectAsync(bool force)
    {
        if (injecting)
        {
            return;
        }
        injecting = true;
        try
        {
            if (!force)
            {
                string? has = await web.EvaluateJavaScriptAsync("window.__gunny ? 'y' : 'n'");
                if (has != null && has.Contains('y'))
                {
                    return;
                }
            }
            if (overlay == null)
            {
                using Stream stream = await FileSystem.OpenAppPackageFileAsync("overlay.js");
                using StreamReader reader = new StreamReader(stream, Encoding.UTF8);
                overlay = await reader.ReadToEndAsync();
            }
            string code = "window.__gunnyCfg=" + AppSettings.ToJs() + ";\n" + overlay;
            string b64 = Convert.ToBase64String(Encoding.UTF8.GetBytes(code));
            await web.EvaluateJavaScriptAsync(
                "(function(){try{var s=atob('" + b64 + "'),b=new Uint8Array(s.length);"
                + "for(var i=0;i<s.length;i++)b[i]=s.charCodeAt(i);"
                + "(0,eval)(new TextDecoder('utf-8').decode(b));return 'ok';}catch(e){return 'error: '+e;}})()");
        }
        catch (Exception e)
        {
            System.Diagnostics.Debug.WriteLine("Gunny overlay: " + e);
        }
        finally
        {
            injecting = false;
        }
    }
}

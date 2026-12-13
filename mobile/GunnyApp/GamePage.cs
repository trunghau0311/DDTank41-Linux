using System.Text;

namespace GunnyApp;

/// <summary>
/// The game: the Gunny website in a full-screen WebView (the game runs in Ruffle there), with the
/// on-screen keys of overlay.js injected into each page, and a ⚙ button for the menu.
/// </summary>
public class GamePage : ContentPage
{
    private readonly WebView web;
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
        web.Navigated += async (_, _) => await InjectAsync(force: true);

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

        Content = new Grid { Children = { web, menu } };

        // the keys are injected again when a page has none (pages loaded by the site's scripts, frames)
        timer = Dispatcher.CreateTimer();
        timer.Interval = TimeSpan.FromSeconds(2);
        timer.Tick += async (_, _) => await InjectAsync(force: false);
    }

    protected override async void OnAppearing()
    {
        base.OnAppearing();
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
        const string settings = "Cài đặt", reload = "Tải lại game", home = "Về trang đăng nhập";
        string keys = AppSettings.ShowControls ? "Ẩn phím bấm" : "Hiện phím bấm";
        string? choice = await DisplayActionSheet("Gunny", "Đóng", null, keys, reload, home, settings);
        if (choice == keys)
        {
            AppSettings.ShowControls = !AppSettings.ShowControls;
            await InjectAsync(force: true);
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

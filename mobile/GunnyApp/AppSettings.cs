using System.Globalization;

namespace GunnyApp;

/// <summary>Settings of the app, kept on the device (Preferences).</summary>
public static class AppSettings
{
    public const string DefaultUrl = "http://trunghau0311.ddns.net:16200/";
    public const double DefaultScale = 1.0;
    public const double DefaultOpacity = 0.7;

    /// <summary>False until the settings were saved once (the first start opens them).</summary>
    public static bool Configured => Preferences.ContainsKey("url");

    /// <summary>The Gunny website (login page), e.g. http://trunghau0311.ddns.net:16200/.</summary>
    public static string Url
    {
        get => Preferences.Get("url", DefaultUrl);
        set => Preferences.Set("url", value);
    }

    /// <summary>Show the on-screen keys.</summary>
    public static bool ShowControls
    {
        get => Preferences.Get("controls", true);
        set => Preferences.Set("controls", value);
    }

    /// <summary>Show the 1-8 keys (the game also has them on screen).</summary>
    public static bool ShowNumbers
    {
        get => Preferences.Get("numbers", true);
        set => Preferences.Set("numbers", value);
    }

    /// <summary>Stretch the game to the whole screen instead of keeping its 5:3 shape.</summary>
    public static bool Stretch
    {
        get => Preferences.Get("stretch", false);
        set => Preferences.Set("stretch", value);
    }

    /// <summary>Vibrate a little when a key is pressed.</summary>
    public static bool Vibrate
    {
        get => Preferences.Get("vibrate", true);
        set => Preferences.Set("vibrate", value);
    }

    /// <summary>Size of the keys, 0.6 to 1.6.</summary>
    public static double Scale
    {
        get => Preferences.Get("scale", DefaultScale);
        set => Preferences.Set("scale", Math.Clamp(value, 0.6, 1.6));
    }

    /// <summary>Opacity of the keys, 0.2 to 1.</summary>
    public static double Opacity
    {
        get => Preferences.Get("opacity", DefaultOpacity);
        set => Preferences.Set("opacity", Math.Clamp(value, 0.2, 1.0));
    }

    /// <summary>The settings as a JavaScript object for overlay.js (window.__gunnyCfg).</summary>
    public static string ToJs()
    {
        static string B(bool b) => b ? "true" : "false";
        return string.Create(CultureInfo.InvariantCulture,
            $"{{controls:{B(ShowControls)},numbers:{B(ShowNumbers)},stretch:{B(Stretch)},vibrate:{B(Vibrate)},scale:{Scale:0.###},opacity:{Opacity:0.###}}}");
    }

    /// <summary>A typed address made usable: http:// added when missing. Null when it is not a web address.</summary>
    public static string? NormalizeUrl(string? text)
    {
        text = (text ?? "").Trim();
        if (text.Length == 0)
        {
            return null;
        }
        if (!text.Contains("://", StringComparison.Ordinal))
        {
            text = "http://" + text;
        }
        return Uri.TryCreate(text, UriKind.Absolute, out Uri? uri) && (uri.Scheme == Uri.UriSchemeHttp || uri.Scheme == Uri.UriSchemeHttps)
            ? uri.ToString()
            : null;
    }
}

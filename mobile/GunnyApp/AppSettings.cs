using System.Globalization;
using System.Text;
using System.Text.Json;

namespace GunnyApp;

/// <summary>Settings of the app, kept on the device (Preferences).</summary>
public static class AppSettings
{
    public const string DefaultUrl = "http://vlcm.ddns.net:16200/";
    public const double DefaultScale = 1.0;
    public const double DefaultOpacity = 0.7;

    /// <summary>False until the settings were saved once (the first start opens them).</summary>
    public static bool Configured => Preferences.ContainsKey("url");

    /// <summary>The Gunny website (login page), e.g. http://vlcm.ddns.net:16200/.</summary>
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

    /// <summary>Where the keys were dragged to: JSON {vertical, keys: {id: [x, y]}} from overlay.js, empty = default places.</summary>
    public static string Layout
    {
        get => Preferences.Get("layout", "");
        set => Preferences.Set("layout", value);
    }

    /// <summary>
    /// Keeps the layout overlay.js returned (base64 of its JSON). It goes back into the page as code, so only JSON
    /// of the expected shape is kept. False when it is not.
    /// </summary>
    public static bool SaveLayout(string? base64)
    {
        try
        {
            string json = Encoding.UTF8.GetString(Convert.FromBase64String((base64 ?? "").Trim('"')));
            using JsonDocument doc = JsonDocument.Parse(json);
            JsonElement keys = doc.RootElement.GetProperty("keys");
            foreach (JsonProperty key in keys.EnumerateObject())
            {
                if (key.Value.GetArrayLength() != 2 || key.Value[0].ValueKind != JsonValueKind.Number || key.Value[1].ValueKind != JsonValueKind.Number)
                {
                    return false;
                }
            }
            if (doc.RootElement.TryGetProperty("sizes", out JsonElement sizes))
            {
                foreach (JsonProperty size in sizes.EnumerateObject())
                {
                    if (size.Value.ValueKind != JsonValueKind.Number)
                    {
                        return false;
                    }
                }
            }
            Layout = JsonSerializer.Serialize(doc.RootElement);
            return true;
        }
        catch (Exception e) when (e is FormatException or JsonException or KeyNotFoundException or InvalidOperationException)
        {
            return false;
        }
    }

    /// <summary>Saved size of a key group ("dpad", "act", "nums") from the layout, 1 when none.</summary>
    public static double LayoutSize(string group)
    {
        try
        {
            using JsonDocument doc = JsonDocument.Parse(Layout);
            return doc.RootElement.GetProperty("sizes").GetProperty(group).GetDouble();
        }
        catch (Exception e) when (e is JsonException or KeyNotFoundException or InvalidOperationException)
        {
            return 1;
        }
    }

    /// <summary>The settings as a JavaScript object for overlay.js (window.__gunnyCfg).</summary>
    public static string ToJs()
    {
        static string B(bool b) => b ? "true" : "false";
        return string.Create(CultureInfo.InvariantCulture,
            $"{{controls:{B(ShowControls)},numbers:{B(ShowNumbers)},stretch:{B(Stretch)},vibrate:{B(Vibrate)},scale:{Scale:0.###},opacity:{Opacity:0.###},layout:{(Layout.Length > 0 ? Layout : "null")}}}");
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

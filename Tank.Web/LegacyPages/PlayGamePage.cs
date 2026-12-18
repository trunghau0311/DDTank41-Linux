using System;
using System.Configuration;
using System.IO;
using System.Net;
using System.Text.RegularExpressions;
using System.Web;
using System.Web.SessionState;
using Tank.Flash;

namespace Tank.Web.LegacyPages
{
    /// <summary>
    /// Port of Tank.Flash/playgame.aspx. Renders the original playgame.aspx markup (filling the
    /// &lt;%= %&gt; expressions) so the page looks the same, and since browsers no longer ship a
    /// Flash plugin it can also inject the Ruffle emulator and shows the direct Loading.swf URL
    /// to open in a standalone Flash Player projector.
    /// </summary>
    public class PlayGamePage : IHttpHandler, IRequiresSessionState
    {
        /// <summary>
        /// Volume slider for the whole game. The client changes music volume / mutes music through
        /// NetStream.soundTransform, which Ruffle does not implement, so its own music setting has no
        /// effect; Ruffle's player volume does work (it applies to music and sound effects alike).
        /// </summary>
        private const string RuffleVolumeControl =
            "<label style=\"margin-right:14px;white-space:nowrap\">Sound <input id=\"ddtVolume\" type=\"range\" min=\"0\" max=\"100\" style=\"vertical-align:middle\"> <span id=\"ddtVolumeText\"></span></label>"
            + "<script>(function () {"
            + "var input = document.getElementById('ddtVolume'), text = document.getElementById('ddtVolumeText'), value = 100;"
            + "try { var saved = localStorage.getItem('ddtVolume'); if (saved !== null) value = +saved; } catch (e) {}"
            + "function apply() { text.textContent = value + '%'; document.querySelectorAll('ruffle-object, ruffle-embed, ruffle-player').forEach(function (p) { try { p.volume = value / 100; } catch (e) {} }); }"
            + "input.value = value; input.addEventListener('input', function () { value = +input.value; try { localStorage.setItem('ddtVolume', value); } catch (e) {} apply(); });"
            + "apply(); setInterval(apply, 2000);"
            + "})();</script>";

        /// <summary>
        /// Ruffle graphics settings, read from the browser's storage before Ruffle loads. Quality: low (no
        /// anti-aliasing), medium (2x), high (4x, slow on weak or integrated GPUs). Renderer: Ruffle's own pick,
        /// or forced to one of its WebGL renderers (which one is faster depends on the GPU and its driver).
        /// Defaults: low on phones, medium on computers.
        /// </summary>
        private const string RuffleGraphicsConfig =
            "var ddtGfx = (function () {"
            + "var g = { quality: /Android|iPhone|iPad|Mobile/i.test(navigator.userAgent) ? 'low' : 'medium', renderer: '' };"
            + "try { var q = localStorage.getItem('ddtQuality'), r = localStorage.getItem('ddtRenderer');"
            + " if (q === 'low' || q === 'medium' || q === 'high') g.quality = q;"
            + " if (r === 'webgl' || r === 'wgpu-webgl') g.renderer = r; } catch (e) {}"
            + "return g; })();";

        /// <summary>The page's controls for the settings above; a change is saved and the page reloads.</summary>
        private const string RuffleGraphicsControl =
            "<label style=\"margin-right:14px;white-space:nowrap\">Đồ họa <select id=\"ddtQuality\">"
            + "<option value=\"low\">Thấp (nhanh nhất)</option><option value=\"medium\">Vừa</option><option value=\"high\">Cao</option></select></label>"
            + "<label style=\"margin-right:14px;white-space:nowrap\">Renderer <select id=\"ddtRenderer\">"
            + "<option value=\"\">Tự động</option><option value=\"webgl\">WebGL</option><option value=\"wgpu-webgl\">WebGL (wgpu)</option></select></label>"
            + "<script>(function () {"
            + "var q = document.getElementById('ddtQuality'), r = document.getElementById('ddtRenderer');"
            + "q.value = ddtGfx.quality; r.value = ddtGfx.renderer;"
            + "function change() { if (!confirm('Tải lại trang để áp dụng?')) { q.value = ddtGfx.quality; r.value = ddtGfx.renderer; return; }"
            + " try { localStorage.setItem('ddtQuality', q.value); localStorage.setItem('ddtRenderer', r.value); } catch (e) {} location.reload(); }"
            + "q.addEventListener('change', change); r.addEventListener('change', change);"
            + "})();</script>";

        public bool IsReusable => false;

        private static string Setting(string key) => ConfigurationManager.AppSettings[key];

        public void ProcessRequest(HttpContext context)
        {
            string loginOnUrl = Setting("LoginOnUrl");
            string username = context.Session["username"] as string;
            string sessionPassword = context.Session["password"] as string;
            string user = HttpUtility.UrlDecode(context.Request["user"]);
            string key = HttpUtility.UrlDecode(context.Request["key"]);
            // The original page tested `== null && ...ToString()`, which threw on an empty session.
            if (string.IsNullOrEmpty(username) || sessionPassword == null || !LoadingManager.Login(user, sessionPassword))
            {
                if (!string.IsNullOrEmpty(username))
                {
                    LoadingManager.Remove(username);
                }
                context.Response.Redirect(loginOnUrl, false);
                return;
            }
            if (string.IsNullOrEmpty(user) || string.IsNullOrEmpty(key))
            {
                context.Response.Redirect(loginOnUrl, false);
                return;
            }

            string editby = context.Request["editby"] == null ? "" : HttpUtility.UrlDecode(context.Request["editby"]);
            string content = "user=" + HttpUtility.UrlEncode(user) + "&key=" + HttpUtility.UrlEncode(key);
            string autoParam = "editby=" + HttpUtility.UrlEncode(editby);
            string flash = Setting("FlashSite");
            string config = Setting("FlashConfig");
            string swfUrl = flash + "Loading.swf?" + content + "&config=" + config;

            string template = File.ReadAllText(Path.Combine(WebSettings.Current.SiteRoot, "playgame.aspx"));
            template = Regex.Replace(template, @"<%@[^%]*%>\s*", "");
            string html = template
                .Replace("<%=Flash %>", WebUtility.HtmlEncode(flash))
                .Replace("<%=Content %>", WebUtility.HtmlEncode(content))
                .Replace("<%=Config %>", WebUtility.HtmlEncode(config))
                .Replace("<%=AutoParam %>", WebUtility.HtmlEncode(autoParam))
                .Replace(" runat=\"server\"", "");

            string extra =
                "<div style=\"position:fixed;left:0;right:0;bottom:0;padding:6px 10px;background:#000c;color:#ddd;font:12px sans-serif;word-break:break-all\">"
                + (WebSettings.Current.Ruffle ? RuffleVolumeControl + RuffleGraphicsControl : "")
                + "Standalone Flash Player: <code style=\"user-select:all\">" + WebUtility.HtmlEncode(swfUrl) + "</code>"
                + (WebSettings.Current.Ruffle ? " &middot; running in Ruffle (Flash emulator)" : "")
                + "</div>";
            if (WebSettings.Current.Ruffle)
            {
                // deviceFontRenderer "canvas": text in device fonts (most of the UI) is drawn with the browser's
                // fonts; Ruffle's built-in fallback font has no Vietnamese stacked diacritics (ắ, ầ, ậ...).
                // quality / renderer: RuffleGraphicsConfig. The quality param of the page's <object>/<embed> is removed:
                // Ruffle lets element params override window.RufflePlayer.config, so its "high" (4x anti-aliasing) won
                // everywhere, phones included, and made the game lag on weak GPUs.
                html = Regex.Replace(html, @"<param\s+name=""quality""[^>]*>\s*", "", RegexOptions.IgnoreCase);
                html = Regex.Replace(html, @"\s+quality=""[^""]*""", "", RegexOptions.IgnoreCase);
                extra = "<script>" + RuffleGraphicsConfig + " window.RufflePlayer = window.RufflePlayer || {}; window.RufflePlayer.config = { allowScriptAccess: true, autoplay: \"on\", unmuteOverlay: \"hidden\", logLevel: \"warn\", quality: ddtGfx.quality, preferredRenderer: ddtGfx.renderer || null, deviceFontRenderer: \"canvas\", socketProxy: " + SocketProxy.RuffleConfig(WebSettings.Current) + " };</script>"
                    + "<script src=\"" + WebUtility.HtmlEncode(WebSettings.Current.RuffleUrl) + "\"></script>" + extra;
            }
            html = html.Replace("</body>", extra + "</body>");

            context.Response.ContentType = "text/html";
            context.Response.Charset = "utf-8";  // the adapter rejects "; charset=" inside ContentType
            context.Response.Write(html);
        }
    }
}

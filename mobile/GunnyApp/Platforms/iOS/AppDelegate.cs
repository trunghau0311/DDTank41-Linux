using Foundation;
using UIKit;

namespace GunnyApp;

[Register("AppDelegate")]
public class AppDelegate : MauiUIApplicationDelegate
{
    protected override MauiApp CreateMauiApp() => MauiProgram.CreateMauiApp();

    public override bool FinishedLaunching(UIApplication application, NSDictionary? launchOptions)
    {
        bool ok = base.FinishedLaunching(application, launchOptions);
        application.IdleTimerDisabled = true;  // keep the screen on while playing
        return ok;
    }
}

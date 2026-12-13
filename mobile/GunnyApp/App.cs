namespace GunnyApp;

public class App : Application
{
    protected override Window CreateWindow(IActivationState? activationState)
    {
        return new Window(new NavigationPage(new GamePage()) { BarBackgroundColor = Color.FromArgb("#141A26") })
        {
            Title = "Gunny",
        };
    }
}

namespace GunnyApp;

/// <summary>Settings: the Gunny website address, and the on-screen keys and game size.</summary>
public class SettingsPage : ContentPage
{
    private readonly Entry url;
    private readonly Switch controls, numbers, stretch, vibrate;
    private readonly Slider scale, opacity;
    private readonly Label scaleText, opacityText, error;

    public SettingsPage(bool firstRun)
    {
        Title = "Cài đặt";
        BackgroundColor = Color.FromArgb("#1D2433");
        NavigationPage.SetHasNavigationBar(this, false);

        url = new Entry
        {
            Text = AppSettings.Url,
            Placeholder = "http://vlcm.ddns.net:16200",
            Keyboard = Keyboard.Url,
            TextColor = Colors.White,
            PlaceholderColor = Colors.Gray,
            BackgroundColor = Color.FromArgb("#141A26"),
            IsSpellCheckEnabled = false,
            IsTextPredictionEnabled = false,
        };
        controls = new Switch { IsToggled = AppSettings.ShowControls };
        numbers = new Switch { IsToggled = AppSettings.ShowNumbers };
        stretch = new Switch { IsToggled = AppSettings.Stretch };
        vibrate = new Switch { IsToggled = AppSettings.Vibrate };
        scale = new Slider { Minimum = 0.6, Maximum = 1.6, Value = AppSettings.Scale };
        opacity = new Slider { Minimum = 0.2, Maximum = 1.0, Value = AppSettings.Opacity };
        scaleText = Text("");
        opacityText = Text("");
        error = new Label { TextColor = Color.FromArgb("#FF8A8A"), IsVisible = false };
        scale.ValueChanged += (_, _) => scaleText.Text = $"Kích thước phím: {scale.Value * 100:0}%";
        opacity.ValueChanged += (_, _) => opacityText.Text = $"Độ đậm phím: {opacity.Value * 100:0}%";
        scaleText.Text = $"Kích thước phím: {scale.Value * 100:0}%";
        opacityText.Text = $"Độ đậm phím: {opacity.Value * 100:0}%";

        Button save = new Button
        {
            Text = firstRun ? "Lưu và vào game" : "Lưu",
            BackgroundColor = Color.FromArgb("#E8A317"),
            TextColor = Color.FromArgb("#1D2433"),
            FontAttributes = FontAttributes.Bold,
        };
        save.Clicked += async (_, _) => await SaveAsync();
        Button reset = new Button { Text = "Mặc định", BackgroundColor = Color.FromArgb("#283149"), TextColor = Colors.White };
        reset.Clicked += (_, _) =>
        {
            url.Text = AppSettings.DefaultUrl;
            controls.IsToggled = numbers.IsToggled = vibrate.IsToggled = true;
            stretch.IsToggled = false;
            scale.Value = AppSettings.DefaultScale;
            opacity.Value = AppSettings.DefaultOpacity;
        };
        Button cancel = new Button { Text = "Hủy", BackgroundColor = Color.FromArgb("#283149"), TextColor = Colors.White, IsVisible = !firstRun };

        Button arrange = new Button { Text = "Lưu và sắp xếp vị trí phím (kéo thả)", BackgroundColor = Color.FromArgb("#283149"), TextColor = Colors.White };
        arrange.Clicked += async (_, _) =>
        {
            GamePage.ArrangeOnShow = true;
            if (!await SaveAsync())
            {
                GamePage.ArrangeOnShow = false;
            }
        };
        Label layoutText = Text(AppSettings.Layout.Length > 0 ? "Vị trí phím: đã sắp xếp riêng." : "Vị trí phím: mặc định.");
        Button defaultLayout = new Button { Text = "Trả vị trí phím về mặc định", BackgroundColor = Color.FromArgb("#283149"), TextColor = Colors.White };
        defaultLayout.Clicked += (_, _) =>
        {
            AppSettings.Layout = "";
            layoutText.Text = "Vị trí phím: mặc định.";
        };
        View layoutSection = new VerticalStackLayout
        {
            Spacing = 8,
            IsVisible = !firstRun,  // arranging needs the game page
            Children =
            {
                new Label { Text = "Bố trí phím", FontSize = 18, FontAttributes = FontAttributes.Bold, TextColor = Color.FromArgb("#FFCC4D") },
                layoutText,
                new Label
                {
                    Text = "Cụm mũi tên và cụm 1–8 kéo theo cả cụm (1–8 xoay được ngang/dọc); BẮN, F, C, X, Z, B kéo từng nút. Cỡ từng cụm chỉnh bằng thanh kéo khi sắp xếp.",
                    TextColor = Color.FromArgb("#AAB3C8"), FontSize = 13,
                },
                new HorizontalStackLayout { Spacing = 10, Children = { arrange, defaultLayout } },
            },
        };
        cancel.Clicked += async (_, _) => await Navigation.PopAsync();

        Content = new ScrollView
        {
            Content = new VerticalStackLayout
            {
                Padding = new Thickness(24, 16),
                Spacing = 10,
                MaximumWidthRequest = 640,
                Children =
                {
                    new Label { Text = "Cài đặt Gunny", FontSize = 22, FontAttributes = FontAttributes.Bold, TextColor = Color.FromArgb("#FFCC4D") },
                    Text("Link web Gunny (trang đăng nhập)"),
                    url,
                    error,
                    Row("Hiện phím bấm trên màn hình", controls),
                    Row("Hiện phím 1 – 8 (vật phẩm / buff)", numbers),
                    Row("Kéo giãn game đầy màn hình (tắt = giữ đúng tỉ lệ)", stretch),
                    Row("Rung nhẹ khi bấm phím", vibrate),
                    scaleText, scale,
                    opacityText, opacity,
                    new HorizontalStackLayout { Spacing = 10, Children = { save, reset, cancel } },
                    layoutSection,
                    new Label
                    {
                        Text = "Phím: ▲▼ chỉnh góc · ◀▶ di chuyển · BẮN (Space) giữ để canh lực, thả để bắn · F bay · "
                            + "X C Z đạo cụ · B POW · 1-8 vật phẩm. Bấm ⚙ góc trên trái để mở menu.",
                        TextColor = Color.FromArgb("#AAB3C8"),
                        FontSize = 13,
                    },
                },
            },
        };
    }

    private static Label Text(string text) => new Label { Text = text, TextColor = Colors.White };

    private static Grid Row(string text, View control)
    {
        Grid grid = new Grid { ColumnDefinitions = { new ColumnDefinition(GridLength.Star), new ColumnDefinition(GridLength.Auto) } };
        Label label = Text(text);
        label.VerticalOptions = LayoutOptions.Center;
        grid.Add(label, 0, 0);
        grid.Add(control, 1, 0);
        return grid;
    }

    private async Task<bool> SaveAsync()
    {
        string? address = AppSettings.NormalizeUrl(url.Text);
        if (address == null)
        {
            error.Text = "Link không hợp lệ, ví dụ: http://vlcm.ddns.net:16200";
            error.IsVisible = true;
            return false;
        }
        AppSettings.Url = address;
        AppSettings.ShowControls = controls.IsToggled;
        AppSettings.ShowNumbers = numbers.IsToggled;
        AppSettings.Stretch = stretch.IsToggled;
        AppSettings.Vibrate = vibrate.IsToggled;
        AppSettings.Scale = scale.Value;
        AppSettings.Opacity = opacity.Value;
        await Navigation.PopAsync();
        return true;
    }
}

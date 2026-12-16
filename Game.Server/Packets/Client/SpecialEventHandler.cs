using Game.Base.Packets;
using Bussiness.Managers;
using log4net;
using MySqlConnector;
using SqlDataProvider.Data;
using System;
using System.Collections.Generic;
using System.Configuration;
using System.Reflection;

namespace Game.Server.Packets.Client
{
    [PacketHandler((byte)ePackageType.SPECIAL_EVENT, "List and claim webshop events")]
    public class SpecialEventHandler : IPacketHandler
    {
        private const byte ListEvents = 0;
        private const byte ClaimEvent = 1;
        private static readonly ILog log = LogManager.GetLogger(MethodBase.GetCurrentMethod().DeclaringType);

        public int HandlePacket(GameClient client, GSPacketIn packet)
        {
            byte operation = packet.ReadByte();
            int eventId = operation == ClaimEvent ? packet.ReadInt() : 0;
            GSPacketIn response = new GSPacketIn((byte)ePackageType.SPECIAL_EVENT, client.Player.PlayerCharacter.ID);
            response.WriteByte(operation);
            bool mailSent = false;

            try
            {
                if (operation == ListEvents)
                {
                    List<SpecialEventInfo> events = LoadActiveEvents(client.Player.PlayerCharacter.UserName);
                    response.WriteBoolean(true);
                    response.WriteInt(events.Count);
                    foreach (SpecialEventInfo info in events)
                    {
                        response.WriteInt(info.Id);
                        response.WriteString(info.Name);
                        response.WriteString(info.StartAt);
                        response.WriteString(info.EndAt);
                        response.WriteString(info.Items);
                        response.WriteBoolean(info.Claimed);
                    }
                }
                else if (operation == ClaimEvent)
                {
                    (bool success, string message) = ClaimActiveEvent(client.Player.PlayerCharacter, eventId);
                    response.WriteBoolean(success);
                    response.WriteString(message);
                    mailSent = success;
                }
                else
                {
                    response.WriteBoolean(false);
                    response.WriteString("Yêu cầu không hợp lệ.");
                }
            }
            catch (Exception e)
            {
                log.Error("Processing a webshop event request failed", e);
                response.WriteBoolean(false);
                response.WriteString("Không thể xử lý sự kiện lúc này. Vui lòng thử lại sau.");
            }

            if (mailSent)
            {
                client.Out.SendMailResponse(client.Player.PlayerCharacter.ID, eMailRespose.Receiver);
            }
            client.Out.SendTCP(response);
            return 0;
        }

        private static List<SpecialEventInfo> LoadActiveEvents(string userName)
        {
            if (string.IsNullOrWhiteSpace(userName))
            {
                throw new InvalidOperationException("The authenticated game account has no user name.");
            }

            List<SpecialEventInfo> events = new List<SpecialEventInfo>();
            using MySqlConnection connection = new MySqlConnection(ConfigurationManager.AppSettings["conString"]);
            connection.Open();
            using MySqlCommand command = new MySqlCommand(
                @"SELECT e.ID, e.Name, e.Items, e.StartAt, e.EndAt,
                         EXISTS (SELECT 1 FROM Project_Player34.Webshop_Event_Claim c
                                 WHERE c.EventID = e.ID AND c.UserName = @UserName) AS Claimed
                  FROM Project_Player34.Webshop_Event e
                  WHERE e.StartAt <= NOW() AND (e.EndAt IS NULL OR e.EndAt > NOW())
                  ORDER BY e.StartAt, e.ID
                  LIMIT 30",
                connection);
            command.Parameters.AddWithValue("@UserName", userName);
            using MySqlDataReader reader = command.ExecuteReader();
            while (reader.Read())
            {
                DateTime? endAt = reader.IsDBNull(reader.GetOrdinal("EndAt"))
                    ? null
                    : reader.GetDateTime("EndAt");
                events.Add(new SpecialEventInfo
                {
                    Id = reader.GetInt32("ID"),
                    Name = reader.GetString("Name"),
                    Items = SummarizeItems(reader.GetString("Items")),
                    StartAt = reader.GetDateTime("StartAt").ToString("dd/MM/yyyy HH:mm"),
                    EndAt = endAt.HasValue ? endAt.Value.ToString("dd/MM/yyyy HH:mm") : "Không giới hạn",
                    Claimed = reader.GetBoolean("Claimed")
                });
            }
            return events;
        }

        private static (bool Success, string Message) ClaimActiveEvent(PlayerInfo player, int eventId)
        {
            if (eventId <= 0 || string.IsNullOrWhiteSpace(player.UserName))
            {
                return (false, "Sự kiện không hợp lệ.");
            }

            using MySqlConnection connection = new MySqlConnection(ConfigurationManager.AppSettings["conString"]);
            connection.Open();
            using MySqlTransaction transaction = connection.BeginTransaction();

            string name;
            string serializedItems;
            bool eventFound;
            using (MySqlCommand command = new MySqlCommand(
                @"SELECT Name, Items FROM Project_Player34.Webshop_Event
                  WHERE ID = @EventID AND StartAt <= NOW() AND (EndAt IS NULL OR EndAt > NOW())
                  FOR UPDATE",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@EventID", eventId);
                using MySqlDataReader reader = command.ExecuteReader();
                eventFound = reader.Read();
                if (eventFound)
                {
                    name = reader.GetString("Name");
                    serializedItems = reader.GetString("Items");
                }
                else
                {
                    name = "";
                    serializedItems = "";
                }
            }
            if (!eventFound)
            {
                transaction.Rollback();
                return (false, "Sự kiện không tồn tại hoặc đã kết thúc.");
            }

            using (MySqlCommand command = new MySqlCommand(
                "SELECT 1 FROM Project_Player34.Webshop_Event_Claim WHERE EventID = @EventID AND UserName = @UserName LIMIT 1",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@EventID", eventId);
                command.Parameters.AddWithValue("@UserName", player.UserName);
                if (command.ExecuteScalar() != null)
                {
                    transaction.Rollback();
                    return (false, "Bạn đã nhận quà sự kiện này rồi.");
                }
            }

            List<ItemInfo> items = ParseEventItems(connection, transaction, serializedItems, out string itemError);
            if (items == null)
            {
                transaction.Rollback();
                return (false, itemError);
            }

            if (!WorldEventMgr.SendItemsToMail(items, player.ID, player.NickName, "Sự kiện: " + name,
                    "Quà sự kiện " + name + "."))
            {
                transaction.Rollback();
                return (false, "Gửi quà thất bại. Bạn có thể thử lại sau.");
            }

            using (MySqlCommand command = new MySqlCommand(
                "INSERT INTO Project_Player34.Webshop_Event_Claim (EventID, UserName) VALUES (@EventID, @UserName)",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@EventID", eventId);
                command.Parameters.AddWithValue("@UserName", player.UserName);
                command.ExecuteNonQuery();
            }

            transaction.Commit();
            return (true, "Đã nhận quà sự kiện \"" + name + "\" vào thư trong game.");
        }

        private static List<ItemInfo> ParseEventItems(
            MySqlConnection connection, MySqlTransaction transaction, string serializedItems, out string error)
        {
            List<ItemInfo> items = new List<ItemInfo>();
            foreach (string entry in serializedItems.Split('|', StringSplitOptions.RemoveEmptyEntries))
            {
                string[] fields = entry.Split(',');
                if (fields.Length < 9
                    || !int.TryParse(fields[0], out int templateId)
                    || !int.TryParse(fields[1], out int count)
                    || !int.TryParse(fields[2], out int validDate)
                    || !int.TryParse(fields[3], out int strengthen)
                    || !int.TryParse(fields[4], out int attack)
                    || !int.TryParse(fields[5], out int defend)
                    || !int.TryParse(fields[6], out int agility)
                    || !int.TryParse(fields[7], out int luck)
                    || !bool.TryParse(fields[8], out bool isBound)
                    || templateId <= 0 || count <= 0 || validDate < 0 || validDate > 3650
                    || strengthen < 0 || strengthen > 15 || attack < 0 || attack > 50
                    || defend < 0 || defend > 50 || agility < 0 || agility > 50 || luck < 0 || luck > 50)
                {
                    error = "Sự kiện có danh sách vật phẩm không hợp lệ. Báo GM kiểm tra.";
                    return null;
                }

                ItemTemplateInfo template = ItemMgr.FindItemTemplate(templateId);
                if (template == null || count > template.MaxCount || !IsWebshopItem(connection, transaction, templateId))
                {
                    error = "Vật phẩm trong sự kiện không còn được phép gửi. Báo GM kiểm tra.";
                    return null;
                }

                ItemInfo item = ItemInfo.CreateFromTemplate(template, 1, 105);
                item.Count = count;
                item.ValidDate = validDate;
                item.StrengthenLevel = strengthen;
                item.AttackCompose = attack;
                item.DefendCompose = defend;
                item.AgilityCompose = agility;
                item.LuckCompose = luck;
                item.IsBinds = isBound;
                items.Add(item);
            }

            if (items.Count == 0)
            {
                error = "Sự kiện chưa có vật phẩm.";
                return null;
            }

            error = null;
            return items;
        }

        private static bool IsWebshopItem(MySqlConnection connection, MySqlTransaction transaction, int templateId)
        {
            using MySqlCommand command = new MySqlCommand(
                "SELECT 1 FROM Project_Player34.Webshop_Obtainable WHERE TemplateID = @TemplateID LIMIT 1",
                connection, transaction);
            command.Parameters.AddWithValue("@TemplateID", templateId);
            return command.ExecuteScalar() != null;
        }

        private static string SummarizeItems(string serializedItems)
        {
            List<string> names = new List<string>();
            foreach (string entry in serializedItems.Split('|', StringSplitOptions.RemoveEmptyEntries))
            {
                string[] fields = entry.Split(',');
                if (fields.Length < 2 || !int.TryParse(fields[0], out int templateId)
                    || !int.TryParse(fields[1], out int count))
                {
                    continue;
                }

                ItemTemplateInfo template = ItemMgr.FindItemTemplate(templateId);
                string itemName = template == null ? "ID " + templateId : template.Name;
                names.Add(itemName + " ×" + count);
            }

            string summary = names.Count == 0 ? "Quà sự kiện" : string.Join(", ", names);
            return summary.Length > 300 ? summary.Substring(0, 297) + "..." : summary;
        }

        private sealed class SpecialEventInfo
        {
            public int Id { get; set; }
            public string Name { get; set; }
            public string StartAt { get; set; }
            public string EndAt { get; set; }
            public string Items { get; set; }
            public bool Claimed { get; set; }
        }
    }
}

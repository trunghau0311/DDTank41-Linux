using Bussiness;
using Bussiness.Managers;
using log4net;
using SqlDataProvider.Data;
using System;
using System.Collections.Generic;
using System.Data;
using System.Reflection;

namespace Game.Logic
{
    /// <summary>
    /// The GM's dungeon drops (webshop GM page, "Rớt đồ phó bản"): items a won dungeon gives each player, each with
    /// its own chance in percent. They come unbound, permanent and not strengthened or composed.
    /// </summary>
    public static class DungeonDropMgr
    {
        private static readonly ILog log = LogManager.GetLogger(MethodBase.GetCurrentMethod().DeclaringType);

        private sealed class Entry
        {
            public int PveId;
            public int HardLevel;
            public int TemplateId;
            public int Count;
            public double Rate;
        }

        private static readonly object s_lock = new object();
        private static List<Entry> s_entries = new List<Entry>();
        private static DateTime s_loaded = DateTime.MinValue;

        // shortcut: re-read the table at most once a minute instead of a reload message from the webshop; upgrade if the table grows big
        private static List<Entry> Entries()
        {
            lock (s_lock)
            {
                if ((DateTime.Now - s_loaded).TotalSeconds >= 60)
                {
                    s_loaded = DateTime.Now;
                    try
                    {
                        List<Entry> list = new List<Entry>();
                        using DungeonDropBussiness business = new DungeonDropBussiness();
                        foreach (DataRow row in business.GetAll().Rows)
                        {
                            list.Add(new Entry
                            {
                                PveId = Convert.ToInt32(row["PveID"]),
                                HardLevel = Convert.ToInt32(row["HardLevel"]),
                                TemplateId = Convert.ToInt32(row["TemplateID"]),
                                Count = Convert.ToInt32(row["Count"]),
                                Rate = Convert.ToDouble(row["Rate"]),
                            });
                        }
                        s_entries = list;
                    }
                    catch (Exception e)
                    {
                        log.Error("Loading the GM dungeon drops failed", e);
                    }
                }
                return s_entries;
            }
        }

        /// <summary>The GM drops one player gets for winning dungeon pveId at hardLevel (each rolled on its own).</summary>
        public static List<ItemInfo> Roll(int pveId, eHardLevel hardLevel)
        {
            List<ItemInfo> items = new List<ItemInfo>();
            foreach (Entry entry in Entries())
            {
                if (entry.PveId != pveId || (entry.HardLevel >= 0 && entry.HardLevel != (int)hardLevel)
                    || Random.Shared.NextDouble() * 100 >= entry.Rate)
                {
                    continue;
                }
                ItemTemplateInfo template = ItemMgr.FindItemTemplate(entry.TemplateId);
                if (template == null)
                {
                    continue;
                }
                ItemInfo item = ItemInfo.CreateFromTemplate(template, Math.Clamp(entry.Count, 1, Math.Max(1, template.MaxCount)), 101);
                if (item != null)
                {
                    item.IsBinds = false;
                    item.ValidDate = 0;
                    items.Add(item);
                }
            }
            return items;
        }
    }
}

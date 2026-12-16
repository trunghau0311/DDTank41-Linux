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
    /// GM-configured dungeon item drops. When configured, these replace the default dungeon item drops;
    /// each card independently rolls the configured chances and awards at most one matching item.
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
                        DataTable table = business.GetAll();
                        if (!table.Columns.Contains("PveID")
                            || !table.Columns.Contains("HardLevel")
                            || !table.Columns.Contains("TemplateID")
                            || !table.Columns.Contains("Count")
                            || !table.Columns.Contains("Rate"))
                        {
                            throw new InvalidOperationException("The webshop dungeon drop query did not return the expected columns.");
                        }

                        foreach (DataRow row in table.Rows)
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

        private static List<Entry> ApplicableEntries(int pveId, eHardLevel hardLevel, out bool configured)
        {
            List<Entry> pveEntries = Entries().FindAll(entry => entry.PveId == pveId);
            List<Entry> difficultyEntries = pveEntries.FindAll(entry => entry.HardLevel == (int)hardLevel);
            if (difficultyEntries.Count > 0)
            {
                configured = true;
                return difficultyEntries;
            }

            List<Entry> allDifficultyEntries = pveEntries.FindAll(entry => entry.HardLevel == -1);
            configured = allDifficultyEntries.Count > 0;
            return allDifficultyEntries;
        }

        public static bool HasConfiguredDrops(int pveId, eHardLevel hardLevel)
        {
            ApplicableEntries(pveId, hardLevel, out bool configured);
            return configured;
        }

        /// <summary>Returns true when GM drops replace the defaults, even if this card rolls no item.</summary>
        public static bool TryRollCard(int pveId, eHardLevel hardLevel, out ItemInfo item)
        {
            item = null;
            List<Entry> entries = ApplicableEntries(pveId, hardLevel, out bool configured);
            if (!configured)
            {
                return false;
            }

            List<Entry> successfulEntries = entries.FindAll(entry => Random.Shared.NextDouble() * 100 < entry.Rate);
            if (successfulEntries.Count == 0)
            {
                return true;
            }

            Entry selected = successfulEntries[Random.Shared.Next(successfulEntries.Count)];
            ItemTemplateInfo template = ItemMgr.FindItemTemplate(selected.TemplateId);
            if (template == null)
            {
                log.WarnFormat("Configured dungeon drop item {0} no longer exists", selected.TemplateId);
                return true;
            }

            item = ItemInfo.CreateFromTemplate(
                template,
                Math.Clamp(selected.Count, 1, Math.Max(1, template.MaxCount)),
                101);
            if (item != null)
            {
                item.IsBinds = false;
                item.ValidDate = 0;
            }
            return true;
        }
    }
}

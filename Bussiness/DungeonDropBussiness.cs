using System.Data;

namespace Bussiness
{
    /// <summary>The GM's dungeon drops, set on the webshop's GM page ("Rớt đồ phó bản"), table Webshop_Dungeon_Drop of Project_Player34.</summary>
    public class DungeonDropBussiness : BaseBussiness
    {
        /// <summary>PveID, HardLevel (-1 = every level), TemplateID, Count, Rate (percent); empty when the table does not exist yet.</summary>
        public DataTable GetAll()
        {
            return db.GetDataTableBySqlcomm("Webshop_Dungeon_Drop", "SELECT PveID, HardLevel, TemplateID, Count, Rate FROM Webshop_Dungeon_Drop");
        }
    }
}

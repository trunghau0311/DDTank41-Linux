package ddt.view
{
   import com.pickgliss.events.FrameEvent;
   import com.pickgliss.ui.ComponentFactory;
   import com.pickgliss.ui.LayerManager;
   import com.pickgliss.ui.controls.Frame;
   import com.pickgliss.ui.controls.ScrollPanel;
   import com.pickgliss.ui.controls.TextButton;
   import com.pickgliss.ui.controls.container.VBox;
   import com.pickgliss.utils.ObjectUtils;
   import ddt.events.CrazyTankSocketEvent;
   import ddt.manager.SocketManager;
   import flash.display.Sprite;
   import flash.events.MouseEvent;
   import flash.text.TextField;
   import flash.text.TextFormat;

   public class NovicePlatinumCard extends Frame
   {
      private var _panel:ScrollPanel;
      private var _list:VBox;
      private var _message:TextField;
      private var _claimPending:Boolean = false;

      public function NovicePlatinumCard()
      {
         super();
         this.titleText = "Sự kiện";
         this._list = new VBox();
         this._list.spacing = 6;
         this._panel = ComponentFactory.Instance.creatComponentByStylename("activeEvents.specialEventScroll");
         this._panel.setView(this._list);
         this.addToContent(this._panel);

         this._message = new TextField();
         this._message.defaultTextFormat = new TextFormat("Arial", 12, 0x542B16);
         this._message.x = 0;
         this._message.y = 305;
         this._message.width = 480;
         this._message.height = 45;
         this._message.multiline = true;
         this._message.wordWrap = true;
         this._message.selectable = false;
         this._message.mouseEnabled = false;
         this.addToContent(this._message);

         this.addEventListener(FrameEvent.RESPONSE, this.__frameResponse);
         SocketManager.Instance.addEventListener(CrazyTankSocketEvent.SPECIAL_EVENT, this.__specialEventResponse);
      }

      public static function showFrame() : void
      {
         var frame:NovicePlatinumCard = ComponentFactory.Instance.creatCustomObject("activeEvents.specialEventFrame") as NovicePlatinumCard;
         frame.show();
      }

      public function setup() : void
      {
         this.show();
      }

      public function show() : void
      {
         LayerManager.Instance.addToLayer(this, LayerManager.GAME_DYNAMIC_LAYER, true, LayerManager.ALPHA_BLOCKGOUND, true);
         this.loadEvents();
      }

      private function loadEvents() : void
      {
         SocketManager.Instance.out.sendSpecialEvent(0);
      }

      private function __specialEventResponse(event:CrazyTankSocketEvent) : void
      {
         var operation:int = event.pkg.readByte();
         var success:Boolean = event.pkg.readBoolean();
         if(operation == 0)
         {
            if(!success)
            {
               this._message.text = event.pkg.readUTF();
               return;
            }
            this._list.disposeAllChildren();
            var count:int = event.pkg.readInt();
            if(count == 0)
            {
               this._list.addChild(this.createLabel("Hiện chưa có sự kiện đang diễn ra."));
            }
            for(var i:int = 0; i < count; i++)
            {
               var eventId:int = event.pkg.readInt();
               var name:String = event.pkg.readUTF();
               var startAt:String = event.pkg.readUTF();
               var endAt:String = event.pkg.readUTF();
               var items:String = event.pkg.readUTF();
               var claimed:Boolean = event.pkg.readBoolean();
               this._list.addChild(this.createEventRow(eventId, name, startAt, endAt, items, claimed));
            }
            this._panel.invalidateViewport();
         }
         else if(operation == 1)
         {
            this._claimPending = false;
            this._message.text = event.pkg.readUTF();
            this.loadEvents();
         }
      }

      private function createEventRow(eventId:int, name:String, startAt:String, endAt:String, items:String, claimed:Boolean) : Sprite
      {
         var row:Sprite = new Sprite();
         row.graphics.beginFill(0xF5E2BB, 0.9);
         row.graphics.drawRoundRect(0, 0, 475, 76, 8, 8);
         row.graphics.endFill();

         var title:TextField = new TextField();
         title.defaultTextFormat = new TextFormat("Arial", 14, 0x6B270C, true);
         title.text = name;
         title.x = 8;
         title.y = 3;
         title.width = 365;
         title.height = 22;
         title.selectable = false;
         title.mouseEnabled = false;
         row.addChild(title);

         var details:TextField = new TextField();
         details.defaultTextFormat = new TextFormat("Arial", 11, 0x302010);
         details.text = "Thời gian: " + startAt + " - " + endAt + "\nQuà: " + items;
         details.x = 8;
         details.y = 25;
         details.width = 360;
         details.height = 46;
         details.multiline = true;
         details.wordWrap = true;
         details.selectable = false;
         details.mouseEnabled = false;
         row.addChild(details);

         var claimButton:TextButton = ComponentFactory.Instance.creatComponentByStylename("activeEvents.activeGetBtn");
         claimButton.x = 372;
         claimButton.y = 23;
         claimButton.width = 92;
         claimButton.text = claimed ? "Đã nhận" : "Nhận quà";
         claimButton.enable = !claimed && !this._claimPending;
         claimButton.name = String(eventId);
         claimButton.addEventListener(MouseEvent.CLICK, this.__claimClick);
         row.addChild(claimButton);
         return row;
      }

      private function createLabel(text:String) : TextField
      {
         var label:TextField = new TextField();
         label.defaultTextFormat = new TextFormat("Arial", 13, 0xFFFFFF, true);
         label.text = text;
         label.width = 470;
         label.height = 28;
         label.selectable = false;
         label.mouseEnabled = false;
         return label;
      }

      private function __claimClick(event:MouseEvent) : void
      {
         var button:TextButton = event.currentTarget as TextButton;
         if(button && !this._claimPending)
         {
            this._claimPending = true;
            button.enable = false;
            SocketManager.Instance.out.sendSpecialEvent(1, int(button.name));
         }
      }

      private function __frameResponse(event:FrameEvent) : void
      {
         if(event.responseCode == FrameEvent.ESC_CLICK || event.responseCode == FrameEvent.CLOSE_CLICK)
         {
            this.dispose();
         }
      }

      override public function dispose() : void
      {
         this.removeEventListener(FrameEvent.RESPONSE, this.__frameResponse);
         SocketManager.Instance.removeEventListener(CrazyTankSocketEvent.SPECIAL_EVENT, this.__specialEventResponse);
         ObjectUtils.disposeObject(this._panel);
         this._panel = null;
         ObjectUtils.disposeObject(this._list);
         this._list = null;
         ObjectUtils.disposeObject(this._message);
         this._message = null;
         super.dispose();
         if(parent)
         {
            parent.removeChild(this);
         }
      }
   }
}

<?php

namespace App\Models;

use Exception;
use App\Events\MessageSent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Http\Controllers\HelpersChatController;

class Contact extends Model
{
    use SoftDeletes;

    public $timestamps = true;

    protected $fillable = [
        'name',
        'phone',
        'deleted_at',
        'created_at',
        'updated_at',
        'last_client_reply_at',
        'last_message',
        'is_last_message_by_contact',
        'has_chat',
        'resolved_chat',
        'user_id',
        'enable_ai_bot',
        'enable_auto_responses',
        'is_chat_with_admin',
        'last_admin_interaction'
    ];
    public function groups()
    {
        return $this->belongsToMany(
            Group::class,
            'groups_contacts',
            'contact_id',
            'group_id'
        );
    }



    public function messages()
    {
        return $this->hasMany(
            Message::class
        )->orderBy('created_at', 'DESC');
    }

    public function microsipCliente()
    {
        return $this->hasOne(\App\Models\BotContactMicrosipCliente::class);
    }

    public function webchatVisitor()
    {
        return $this->hasOne(\App\Models\WebChatVisitor::class);
    }


    private function trimString($str, $maxLength)
    {
        if (mb_strlen($str) <= $maxLength) {
            return $str;
        } else {
            $trimmed = mb_substr($str, 0, $maxLength);
            $lastSpaceIndex = mb_strrpos($trimmed, ' ');

            if ($lastSpaceIndex !== false) {
                return mb_substr($trimmed, 0, $lastSpaceIndex) . '...';
            } else {
                return $trimmed . '...';
            }
        }
    }




    public function sendDemoMessage($content, $is_message_by_contact = true, $is_campaign_messages = false, $messageType = "TEXT", $fb_message_id = null)
    {
        //Check that all is set ok

        //Create the messages
        $messageToBeSend = Message::create([
            "contact_id" => $this->id,
            "value" => $messageType == "TEXT" ? $content : "",
            "header_image" => $messageType == "IMAGE" ? $content : "",
            "header_document" => $messageType == "DOCUMENT" ? $content : "",
            "header_video" => $messageType == "VIDEO" ? $content : "",
            "header_location" => $messageType == "LOCATION" ? $content : "",
            "is_message_by_contact" => $is_message_by_contact,
            "is_campign_messages" => $is_campaign_messages,
            "status" => 1,
            "buttons" => "[]",
            "components" => "",
            "fb_message_id" => $fb_message_id
        ]);
        $messageToBeSend->save();
    }



    /**
     * $reply - Reply - The reply to be send
     */
    public function sendReply(Reply $reply)
    {
        //Create the message
        $buttons = [];

        for ($i = 1; $i < 4; $i++) {
            if ($reply->{"button" . $i} != "") {
                $buttons[sizeof($buttons)] = [
                    "type" => "reply",
                    "reply" => [
                        "id" => $reply->{"button" . $i . "_id"},
                        "title" => $reply->{"button" . $i}
                    ]
                ];
            }
        }


        //If buttons is empty array
        $is_cta = false;
        if (sizeof($buttons) == 0) {
            //Check if we have set and not empty button_name and button_url
            if ($reply->button_name && $reply->button_name != "" && $reply->button_url && $reply->button_url != "") {
                $is_cta = true;
                $buttons[0] = [
                    "name" => "cta_url",
                    "parameters" => [
                        "display_text" => $reply->button_name,
                        "url" => $reply->button_url
                    ]
                ];
            }

        }



        $messageToBeSend = Message::create([
            "contact_id" => $this->id,
            "company_id" => $this->company_id,
            "value" => $reply->text,
            "header_text" => $reply->header,
            "footer_text" => $reply->footer,
            "buttons" => json_encode($buttons),
            "is_message_by_contact" => false,
            "is_campign_messages" => false,
            "status" => 1,
            "fb_message_id" => null
        ]);
        $messageToBeSend->save();
        if ($is_cta) {
            $messageToBeSend->is_cta = true;
        }


        $this->last_support_reply_at = now();
        $this->is_last_message_by_contact = false;
        $this->sendMessageToWhatsApp($messageToBeSend, $this);
        //Find the user of the company
        $companyUser = Company::first()->user;
        event(new AgentReplies($companyUser, $messageToBeSend, $this));

        $this->last_message = $this->trimString($reply->text, 40);
        $this->update();

        return $messageToBeSend;

    }


    public function botReply($text, $messageToBeSend)
    {

        //Reply bot
        $contact = Contact::where('id', $messageToBeSend['contact_id'])->get()->first();

        // FlowMaker (Prompt 4.5): el dispatch del motor se movio a
        // WhatsappWebhookController::handle(). Ahi el payload crudo del webhook si
        // expone button_id / list_id / coordenadas / media, cosa que aqui no llega
        // (las ramas interactive del controller ni siquiera pasan por este funnel).
        // En este metodo queda unicamente el bot legacy de saludos/agradecimiento.

        $existsConversacion = RegistroConversacion::where('id_user', $contact->user_id)->where("id_contacto", $contact->id)->whereNull('finish_at')->exists();


        $saludos = ["HOLA", "DIAS", "BUENAS", "BUENOS", "QUE TAL", "COMO ESTAS", "DIA", "BUEN", "HAY ALGUIEN", "HELLO", "TARDE", "NOCHE", "QUE ONDA", "QUE ROLLO"];

        $patronesAgradecimiento = ["GRACIAS", "THANK YOU", "MERCI", "DANK", "ARIGATO", "TAK", "GRACIA"];


        function str_contains_any($text, $patterns)
        {
            foreach ($patterns as $pattern) {
                if (stripos($text, $pattern) !== false) {
                    return true;
                }
            }
            return false;
        }
        if (str_contains_any($text, $patronesAgradecimiento)) {

            $mensajeDenada = Config::where('key', 'respuestaAgradecimiento')->first();

            $mensajeDenada = $mensajeDenada->value;
            $mensajeDenada = str_replace([" \r\n", " \r", " \n"], '\n', $mensajeDenada);
            \Log::debugt($mensajeDenada);


            HelpersChatController::enviarMensajeRandom($contact->id, $mensajeDenada);

        } else if (
            $contact->enable_auto_responses
            && str_contains_any(strtoupper($text), $saludos)
            && $existsConversacion == null
            && $contact->is_chat_with_admin == 0
            && $contact->user_id == null
        ) {
            HelpersChatController::enviarConsultores($messageToBeSend['contact_id']);

        } elseif ($contact->user_id == null && $contact->is_chat_with_admin == 0 && $contact->enable_auto_responses == 1) {

            $mensajeExplicacion = 'Ups, no entendí muy bien 🤖 ¿Podrías intentar esribiendo Hola de nuevo? Para iniciar una conversación.';

            HelpersChatController::enviarMensajeRandom($contact->id, $mensajeExplicacion);

        } else
            return;






    }



    /**
     * $content- String - The content to be stored, text or link
     * $is_message_by_contact - Boolean - is this a message send by contact - RECEIVE
     * $is_campaign_messages - Boolean - is this a message generated from campaign
     * $messageType [TEXT | IMAGE | VIDEO | DOCUMENT ]
     * $fb_message_id String - The Facebook message ID
     */
    public function sendMessage($content, $is_message_by_contact = true, $is_campaign_messages = false, $messageType = "TEXT", $fb_message_id = null, $context = null, $skipBotReply = false)
    {
        //Check that all is set ok

        //If message is from contact, and fb_message_id is set, check if the message is already in the system
        if ($is_message_by_contact && $fb_message_id) {
            $message = Message::where('fb_message_id', $fb_message_id)->first();
            if ($message) {
                return $message;
            }
        }

        //Create the messages
        $messageToBeSend = Message::create([
            "contact_id" => $this->id,
            "value" => $messageType == "TEXT" ? $content : "",
            "header_image" => $messageType == "IMAGE" ? $content : "",
            "header_document" => $messageType == "DOCUMENT" ? $content : "",
            "header_video" => $messageType == "VIDEO" ? $content : "",
            "header_audio" => $messageType == "AUDIO" ? $content : "",
            "header_location" => $messageType == "LOCATION" ? $content : "",
            "is_message_by_contact" => $is_message_by_contact,
            "is_campign_messages" => $is_campaign_messages,
            "status" => 1,
            "buttons" => "[]",
            "components" => "",
            "fb_message_id" => $fb_message_id,
            "context_fb_message_id" => $context
        ]);
        $messageToBeSend->save();
        event(new MessageSent($messageToBeSend));



        //Update the contact last message, time etc


        if (!$is_campaign_messages) {
            $this->has_chat = true;
            $this->last_reply_at = now();
            if ($is_message_by_contact) {
                $this->last_client_reply_at = now();
                $this->is_last_message_by_contact = true;

                //Reply bots
                // $skipBotReply lo usa el webhook controller cuando el FlowMaker
                // ya proceso el mensaje: se persiste para el chat del agente pero
                // no se vuelve a disparar el bot legacy.
                if (!$skipBotReply) {
                    $this->botReply($content, $messageToBeSend);
                }

                //Notify
                /*   event(new ContactReplies(auth()->user(), $messageToBeSend, $this));
                   event(new Chatlistchange($this->id, 1));*/


            } else {
                $consultor = auth()->user();

                if (!$consultor->hasRole('staff') && $consultor->id !== $this->user_id) {
                    throw new Exception('[contact]');
                }

                $this->last_support_reply_at = now();
                $this->is_last_message_by_contact = false;
                $this->sendMessageToWhatsApp($messageToBeSend, $this);
                event(new MessageSent($messageToBeSend));

                // event(new AgentReplies(auth()->user(), $messageToBeSend, $this));
            }
        }
        $this->last_message = $this->trimString($content, 40);
        $this->update();





        return $messageToBeSend;
    }



    private function getCountryByPhoneNumber($phoneNumber)
    {

        if (strpos($phoneNumber, '+') !== 0) {
            $phoneNumber = '+' . $phoneNumber;
        }

        //$prefixes = Country::pluck('id', 'phone_code');
        $prefixes = "52";

        // Use regular expression to extract the prefix
        if (preg_match('/^\+(\d{1})/', $phoneNumber, $matches)) {
            $prefix = $matches[1];

            // Check if the prefix exists in the array
            if (isset($prefixes[$prefix])) {
                return $prefixes[$prefix];
            } else if (preg_match('/^\+(\d{2})/', $phoneNumber, $matches)) {
                $prefix = $matches[1];

                // Check if the prefix exists in the array
                if (isset($prefixes[$prefix])) {
                    return $prefixes[$prefix];
                } else if (preg_match('/^\+(\d{3})/', $phoneNumber, $matches)) {
                    $prefix = $matches[1];

                    // Check if the prefix exists in the array
                    if (isset($prefixes[$prefix])) {
                        return $prefixes[$prefix];
                    }
                }
            }
        }

        return null;
    }
}

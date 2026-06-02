<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Group;
use App\Models\Contact;
use App\Models\GroupContact;
use Illuminate\Http\Request;
use App\Imports\ContactsImport;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelWriter;

class ContactController extends Controller
{
    public function index(Request $request)
    {
        Log::info($request);
        $page = $request->get('page', 1); // Página actual
        $perPage = $request->get('per_page', 10); // Elementos por página
        $search = $request->get('search', null); // Término de búsqueda

        $contactsQuery = Contact::leftJoin('groups_contacts', 'groups_contacts.contact_id', '=', 'contacts.id')
            ->leftJoin('groups', 'groups.id', '=', 'groups_contacts.group_id')
            ->select(
                'contacts.*',
                'groups.name as group_name',
                'groups.id as group_id',
                \DB::raw("(SELECT COUNT(*)
                    FROM messages a
                    WHERE a.contact_id = contacts.id
                      AND (a.read = 0 OR a.read IS NULL)
                      AND a.is_message_by_contact = 1
                ) as unread_messages_count")
            );

        // Agregar filtro de búsqueda si se proporciona
        if ($search != null && $search != 'null') {
            $contactsQuery->where(function ($query) use ($search) {
                $query->where('contacts.name', 'like', '%' . $search . '%')
                    ->orWhere('contacts.phone', 'like', '%' . $search . '%')
                    ->orWhere('groups.name', 'like', '%' . $search . '%');
            });
        }

        // Aplicar orden y paginación
        $contacts = $contactsQuery->orderBy('contacts.last_reply_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return ApiResponse::response('success', 'Contacts retrieved successfully', $contacts);
    }
    public function indexReportes(Request $request)
    {
        // $search = $request->get('search', null);
        // $contactsQuery = Contact::leftJoin('groups_contacts', 'groups_contacts.contact_id', '=', 'contacts.id')
        //     ->leftJoin('groups', 'groups.id', '=', 'groups_contacts.group_id')
        //     ->select(
        //         'contacts.*',
        //         'groups.name as group_name',
        //         'groups.id as group_id',
        //         \DB::raw("(SELECT COUNT(*)
        //             FROM messages a
        //             WHERE a.contact_id = contacts.id
        //               AND (a.read = 0 OR a.read IS NULL)
        //               AND a.is_message_by_contact = 1
        //         ) as unread_messages_count")
        //     );

        // // Agregar filtro de búsqueda si se proporciona
        // if ($search != null && $search != 'null') {
        //     $contactsQuery->where(function ($query) use ($search) {
        //         $query->where('contacts.name', 'like', '%' . $search . '%')
        //             ->orWhere('contacts.phone', 'like', '%' . $search . '%');
        //             // ->orWhere('groups.name', 'like', '%' . $search . '%');
        //     });
        // }

        // // Aplicar orden y paginación
        // $contacts = $contactsQuery->orderBy('contacts.last_reply_at', 'desc')->limit('1000');
        $contacts = Contact::all();
        return ApiResponse::response('success', 'Contacts retrieved successfully', $contacts);
    }

    public function indexChat(Request $request)
    {
        // Obtener el número de página desde la solicitud, o establecer un valor predeterminado
        $page = $request->get('page', 1); // 1 es el valor predeterminado si no se proporciona
        $channel = $request->get('channel', 'all');

        // Obtener los contactos con la paginación, puedes especificar el número de elementos por página (ej. 100)
        $contactsQuery = Contact::leftJoin('groups_contacts', 'groups_contacts.contact_id', '=', 'contacts.id')
            ->leftJoin('groups', 'groups.id', '=', 'groups_contacts.group_id')
            ->leftJoin('webchat_visitors', 'webchat_visitors.contact_id', '=', 'contacts.id')
            ->select(
                'contacts.*',
                'groups.name as group_name',
                'groups.id as group_id',
                'webchat_visitors.id as webchat_visitor_id',
                \DB::raw("(SELECT COUNT(*)
                    FROM messages a
                    WHERE a.contact_id = contacts.id
                      AND (a.read = 0 OR a.read IS NULL)
                      AND a.is_message_by_contact = 1
                ) as unread_messages_count")
            );

        if ($channel === 'webchat') {
            $contactsQuery->whereNotNull('webchat_visitors.id');
        } elseif ($channel === 'whatsapp') {
            $contactsQuery->whereNull('webchat_visitors.id');
        }

        // Multi-numero (Prompt 10): filtrar por el numero de WhatsApp que
        // recibio/envio mensajes a ese contacto. whereExists evita columnas
        // ambiguas con los leftJoin de arriba.
        $botPhoneId = $request->get('bot_phone_id', 'all');
        if ($botPhoneId !== 'all' && $botPhoneId !== null && $botPhoneId !== '') {
            $contactsQuery->whereExists(function ($q) use ($botPhoneId) {
                $q->select(\DB::raw(1))
                    ->from('messages')
                    ->whereColumn('messages.contact_id', 'contacts.id')
                    ->where('messages.bot_phone_id', $botPhoneId);
            });
        }

        $contacts = $contactsQuery
            ->orderBy('contacts.last_reply_at', 'desc')
            ->paginate(150, ['*'], 'page', $page);

        // Retornar la respuesta en formato JSON
        return ApiResponse::response('success', 'Contacts retrieved successfully', $contacts);
    }
    // Mostrar un contacto específico
    public function show($id)
    {
        $contact = Contact::find($id);
        if (!$contact) {
            return ApiResponse::response('error', 'Contact not found', [], 404);
        }
        return ApiResponse::response('success', 'Contact retrieved successfully', $contact);
    }

    // Crear un nuevo contacto
    public function store(Request $request)
    {
        $json = json_decode($request->getContent(), true); // 'true' convierte el JSON a array asociativo

        if (empty($json)) {
            return ApiResponse::response('Invalid JSON', code: 400);
        }

        try {
            $json['phone'] = "521" . $json['phone'];

            $validatedData = Validator::make($json, [
                'name' => 'required|string|max:255',
                'phone' => 'required|string|max:255',
                'group_id' => 'nullable|integer|exists:groups,id',
            ]);

            if ($validatedData->fails()) {
                return ApiResponse::response('Error en los datos proporcionados', $validatedData->errors(), code: 400);
            }

            // Verificar nombre único
            $existingName = Contact::where('name', $json['name'])->first();
            if ($existingName && (!isset($json['id']) || $existingName->id != $json['id'])) {
                return ApiResponse::response(status: 'error', message: 'El nombre de contacto ya está en uso. Por favor, elige otro.', code: 400);
            }

            // Verificar teléfono único
            $existingPhone = Contact::where('phone', $json['phone'])->first();
            if ($existingPhone && (!isset($json['id']) || $existingPhone->id != $json['id'])) {
                return ApiResponse::response(status: 'error', message: 'El número de teléfono ya está en uso. Por favor, elige otro número.', code: 400);
            }


            $contact = Contact::create(array_merge($validatedData->validated(), [
                'created_at' => now(),
            ]));


            if (!empty($json['group_id'])) {
                $group = Group::find($json['group_id']);
                $group->contacts()->attach($contact->id);
            }

            return ApiResponse::response('success', 'Contact created successfully', $contact, 201);

        } catch (Exception $e) {
            Log::error('Error al crear el contacto: ' . $e->getMessage());
            return ApiResponse::response(
                status: 'error',
                message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this),
                code: 500
            );
        }
    }



    // Actualizar un contacto existente y asignarlo a un grupo
    public function update(Request $request, $id)
    {
        $json = json_decode($request->getContent(), true);

        if (empty($json)) {
            return ApiResponse::response('Invalid JSON', code: 400);
        }

        try {

            $json['phone'] = "521" . $json['phone'];

            $contact = Contact::find($id);
            if (!$contact) {
                return ApiResponse::response('error', 'Contact not found', [], 404);
            }

            $validatedData = Validator::make($json, [
                'name' => 'sometimes|required|string|max:255|unique:contacts,name,' . $id,
                'phone' => 'sometimes|required|string|max:255',
                'group_id' => 'nullable|integer|exists:groups,id',
            ]);

            if ($validatedData->fails()) {
                return ApiResponse::response('Error en los datos proporcionados', $validatedData->errors(), code: 400);
            }

            $existingName = Contact::where('name', $json['name'])->first();

            if ($existingName && (!isset($json['id']) || $existingName->id != $json['id'])) {
                return ApiResponse::response(status: 'error', message: 'El nombre de contacto ya está en uso. Por favor, elige otro.', code: 400);
            }


            $existingPhone = Contact::where('phone', $json['phone'])->first();

            if ($existingPhone && (!isset($json['id']) || $existingPhone->id != $json['id'])) {

                return ApiResponse::response(status: 'error', message: 'El número de teléfono ya está en uso. Por favor, elige otro número.', code: 400);

            }

            $contact->update($validatedData->validated());

            if (array_key_exists('group_id', $json)) {

                if ($json['group_id'] === null) {

                    GroupContact::where('contact_id', $contact->id)->delete();

                } else {

                    $group = Group::find($json['group_id']);

                    if (!$group->contacts()->where('contact_id', $contact->id)->exists()) {

                        GroupContact::where('contact_id', $contact->id)->delete();

                        $group->contacts()->attach($contact->id);

                    }
                }
            }

            return ApiResponse::response('success', 'Contact updated and assigned to group successfully', $contact);
        } catch (Exception $e) {
            return ApiResponse::response(
                status: 'error',
                message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this),
                code: 500
            );
        }
    }

    public function destroy($id)
    {
        $contact = Contact::find($id);
        if (!$contact) {
            return ApiResponse::response('error', 'Contact not found', [], 404);
        }
        $contactGroup = GroupContact::where('contact_id', $contact->id);

        $contactGroup->delete();

        $contact->delete();
        return ApiResponse::response('success', 'Contact deleted successfully');
    }
    public function mensajesPendientes()
    {
        // Contar los mensajes que no han sido leídos (read = 0)
        $unreadMessagesCount = \DB::selectOne("SELECT COUNT(*) as count FROM messages WHERE `read` IS NULL OR `read` = 0")->count;

        return ApiResponse::response('success', 'Unread messages count retrieved successfully', ['unread_count' => $unreadMessagesCount]);
    }

    public function getContactTableColumns()
    {
        try {
            // Obtener los nombres de las columnas de la tabla 'contacts'
            $columns = Schema::getColumnListing('contacts');

            return ApiResponse::response('success', 'Contact table columns retrieved successfully', $columns);
        } catch (Exception $e) {
            // Manejar cualquier excepción
            return ApiResponse::response(
                status: 'error',
                message: 'Error: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls',
        ]);

        $import = new ContactsImport();

        Excel::import($import, $request->file('file'));


        if (!empty($import->getErrors())) {
            return response()->json([
                'message' => 'Algunos contactos no pudieron ser importados.',
                'errors' => $import->getErrors(),
            ], 400);
        }

        return response()->json(['message' => 'Contactos importados correctamente.']);
    }

    public function downloadExcelWithErrors(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'errors' => 'required|array',
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'Invalid input'], 422);
            }

            $errors = $request->input('errors');

            // Convertir los errores en una colección
            $data = collect($errors)->map(function ($error) {
                return [
                    'nombre' => $error['row']['nombre'] ?? '',
                    'telefono' => $error['row']['telefono'] ?? '',
                    'grupo' => $error['row']['grupo'] ?? '',
                    'errores' => implode(', ', $error['errors'] ?? []),
                ];
            });

            $fileName = 'ErroresImportacion.xlsx';

            // Crear y devolver el Excel
            return Excel::download(new class ($data) implements \Maatwebsite\Excel\Concerns\FromCollection, \Maatwebsite\Excel\Concerns\WithHeadings {
                private $data;
                public function __construct($data)
                {
                    $this->data = $data;
                }
                public function collection()
                {
                    return $this->data;
                }
                public function headings(): array
                {
                    return ['Nombre', 'Teléfono', 'Grupo', 'Errores'];
                }
            }, $fileName);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }





}

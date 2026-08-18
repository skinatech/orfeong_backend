<?php

namespace api\modules\version1\controllers\gestionDocumental;

use Yii;
use yii\web\Controller;
use yii\web\Response;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use api\components\HelperEncryptAes;
use api\components\HelperFiles;
use api\components\HelperLog;
use api\components\HelperLanguageSelector;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use api\models\UserDetalles;
use api\models\DocsDigitalizadosArchivoPlano;
use api\models\DocumentosDigitalizados;
use api\components\HelperQueryDb;
use api\components\HelperDynamicForms;
use yii\web\UploadedFile;
use api\components\HelperBodega;
use api\components\HelperExcelReaderDigitalizados;
use api\models\CgEstados;
use yii\db\Transaction;
use api\components\HelperValidatePermits;

class DocumentosDigitalizadosController extends Controller
{
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        unset($behaviors['authenticator']);
        return [
            [
                'class' => 'yii\filters\ContentNegotiator',
                'only' => ['create', 'index', 'update'],
            ],
            'corsFilter' => [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'authenticator' => [
                'class' => CompositeAuth::class,
                'authMethods' => [
                    HttpBasicAuth::class,
                    HttpBearerAuth::class,
                    QueryParamAuth::class,
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'index'  => ['GET'],
                    'index-one'  => ['GET'],
                    'index-two'  => ['GET'],
                    'validate'  => ['GET'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }

    /**
     * Lists all DocumentosDigitalizados models.
     * @return mixed
     */
    public function actionIndex($request)
    {
        if (!empty($request)) {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }
        //return $request;
        //Lista de usuarios
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecords'];

        //Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
        if ( HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            if (is_array($request)) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {

                        if ($key == 'inputFilterLimit') {
                            $limitRecords = $info;
                            continue;
                        }

                        //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                        if ($key == 'fechaInicial' || $key == 'fechaFinal' || $key == 'isRadicado') {
                            if( isset($info) && $info !== null && trim($info) !== ''){
                                $dataWhere[$key] =  $info;
                            }

                        } 
                        elseif ($key == 'idUser') {
                            if ($info !== null) {
                                $dataWhere[$key] =  $info;
                            }

                        }
                        elseif ($key == 'nombreArchivo') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        else {
                            if( isset($info) && $info !== null){
                                # Validacion cuando es un array
                                if(is_array($info) && !empty($info)){
                                    $dataWhere[$key] = $info;
                                } elseif($info != '') {  // O un string
                                    $dataWhere[$key] = $info;
                                }
                            }
                        }
                    }
                }
            }

            # Validación del nombre y documento de los remitentes
            $idUser = [];


            # Nivel de busqueda del logueado
            $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;


            $query = DocsDigitalizadosArchivoPlano::find()
            ->select([
                'docsDigitalizadosArchivoPlano.idArchivoPlano',
                'nombreArchivoPlano',
                'cantidadRegistros',
                'docsDigitalizadosArchivoPlano.idUser',
                'fechaCarga',
                'observacionArchivoPlano',
                'estado'
            ]);

            if (!empty($dataWhere)) {
                if (isset($dataWhere['fechaInicial']) && isset($dataWhere['fechaFinal'])) {
                    $query->andFilterWhere(['between', 'fechaCarga', $dataWhere['fechaInicial'], $dataWhere['fechaFinal']]);
                }

                if (!empty($dataWhere['idUser'])) {
                    $query->andWhere(['docsDigitalizadosArchivoPlano.idUser' => $dataWhere['idUser']]);
                }

                if (!empty($dataWhere['nombreArchivo'])) {
                    $query->andWhere(['like', 'nombreArchivoPlano', $dataWhere['nombreArchivo']]);
                }

                // Puedes agregar más filtros aquí según tus necesidades
            }

            $relacionDocsDigitalizadosArchivoPlano = $query
            ->limit($limitRecords)
            ->orderBy(['idArchivoPlano' => SORT_ASC])
            ->asArray()
            ->all();

            // Reversar el orden
            $modelRelation = $relacionDocsDigitalizadosArchivoPlano;

            $dataList = [];

            foreach ($modelRelation as $infoRelation) {
                $modelUserDetalle = UserDetalles::findOne(['idUser' => $infoRelation['idUser']]);

                $nombreUser = $modelUserDetalle
                    ? $modelUserDetalle->nombreUserDetalles . ' ' . $modelUserDetalle->apellidoUserDetalles
                    : 'Usuario no encontrado';

                $dataBase64Params = [
                    str_replace(['/', '+'], ['_', '-'], base64_encode($infoRelation['idArchivoPlano'])),
                    str_replace(['/', '+'], ['_', '-'], base64_encode($infoRelation['nombreArchivoPlano'])),
                ];

                $dataList[] = [
                    'data' => $dataBase64Params,
                    'idArchivoPlano' => $infoRelation['idArchivoPlano'],
                    'nombreArchivoPlano' => $infoRelation['nombreArchivoPlano'],
                    'cantidadDocumentos' => $infoRelation['cantidadRegistros'],
                    'usuarioCarga' => $nombreUser,
                    'fechaCarga' => $infoRelation['fechaCarga'],
                    'observacionArchivoPlano' => $infoRelation['observacionArchivoPlano'],
                    'statusText' => CgEstados::getTextoEstado('documentoDigitalizadoArchivo', $infoRelation['estado']),
                    // 'statusText' => Yii::$app->params['statusDocsPrincipalesNumber'][$infoRelation['estado']],
                    'status' => $infoRelation['estado'],
                    'rowSelect' => false,
                    'idInitialList' => 0,
                ];
            }

            // Preparar formulario y respuesta
            $formType = HelperDynamicForms::setListadoBD('indexDocumentosDigitalizados');

            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords)
                    ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation), 'limitRecords' => $limitRecords])
                    : false,
                'status' => 200,
            ];

            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt($response, true);
        } else {
            self::FunctionLogUsers();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    

    public function actionUploadFilePlain($request)
    {
        $archivo = UploadedFile::getInstanceByName('archivoPlano');
        if (!empty($request)) {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }
        $observacion =  $request['dataObservacion'];
        if (!$archivo || !$observacion) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }



        $pathUploadFile = Yii::$app->params['digitizedFromFile']['foldersDigitizedFile'] . "/" . date('Y') . '/';
        $routeFileErrors = Yii::$app->params['digitizedFromFile']['foldersErrores'] . "/" . date('Y') . '/';

        $filename = Yii::$app->user->identity->id . '_' . time() . '_' . $archivo->name;
        $filenameErrors = Yii::$app->user->identity->id . '_' . time() . '_' . 'errores.txt';

        // Verificar que la carpeta exista y crearla en caso de que no exista
        if (!HelperBodega::createDirectory($pathUploadFile)['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];

            return HelperEncryptAes::encrypt($response, true);
        }

        if (!HelperBodega::createDirectory($routeFileErrors)['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];

            return HelperEncryptAes::encrypt($response, true);
        }

        if (!HelperBodega::saveUploadedFile($pathUploadFile, $filename, $archivo)) {

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }


        // Leer archivo Excel
        try {
            $path =Yii::getAlias('@webroot/bodega/').$pathUploadFile.$filename;
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $hoja = $spreadsheet->getActiveSheet();
            $datos = $hoja->toArray();

            // Validar columnas
            $columnasEsperadas = [
                "Número de orden", "Nombre cliente","Número identificación", "Fecha inicial", "Notas", "Serie", "Subserie",
                "Tipo documental", "Nombre del expediente", "Ruta del archivo", "Nombre del archivo"
            ];

            $cabecera = array_map('trim', $datos[0]);
            if ($cabecera !== $columnasEsperadas) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' =>'El formato del archivo no es el correcto.',
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
                
            }

           // Validar todas las filas y campos vacíos
            $errores = [];
            $contadorFilasVacias = 0;
            $cantidadRegistros = 0;
            for ($i = 1; $i < count($datos); $i++) {
                $fila = array_values($datos[$i]);
                // Verifica si toda la fila está vacía
                $filaVacia = true;
                foreach ($fila as $valor) {
                    if (trim($valor) !== '') {
                        $filaVacia = false;
                        break;
                    }
                }

                if ($filaVacia) {
                    $contadorFilasVacias++;
                    if ($contadorFilasVacias >= 2) {
                        // Se detectaron dos filas completamente vacías, se asume fin del archivo
                        break;
                    }
                    continue; // No procesa filas vacías
                } else {
                    $contadorFilasVacias = 0; // Reinicia si encuentra una fila con datos
                }
                   // Contamos la fila como válida
                $cantidadRegistros++;
                foreach ($datos[$i] as $j => $campo) {
                    if (trim($campo) === '') {
                        $errores[] = "<b>Fila " . ($i) . "</b>, campo <b>'" . $cabecera[$j] . "'</b> está vacío.<br>";
                    }
                }
            }

            if (!empty($errores)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => "El archivo tiene campos vacíos.",
                    'data' => ['error' => $errores],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $archivoPlano = new DocsDigitalizadosArchivoPlano();
            $archivoPlano->nombreArchivoPlano = $filename;
            $archivoPlano->nombreArchivoErrores = $filenameErrors;
            $archivoPlano->rutaArchivoPlano = $pathUploadFile;
            $archivoPlano->rutaArchivoErrores = $routeFileErrors;
            $archivoPlano->cantidadRegistros = $cantidadRegistros;
            $archivoPlano->observacionArchivoPlano = $observacion;
            $archivoPlano->fechaCarga = date('Y-m-d H:i:s');
            $archivoPlano->idUser = Yii::$app->user->identity->id;
            $archivoPlano->save();

            $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'messageSaveDocDig');
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => $message,
                
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Exception $e) {
            Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => "Erro.",
                    'data' => ['error' => 'Error al procesar el archivo: ' . $e->getMessage()],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            
        }
    }

    public function actionValidateFile($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $id = $request['idArchivoPlano'];

        $ddp = DocsDigitalizadosArchivoPlano::findOne($id);

        if (empty($ddp)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['Archivo plano no encontrado']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //ruta del archivo de excel
        $rutaArchivo = Yii::getAlias('@webroot') . '/bodega/' . $ddp['rutaArchivoPlano'] . $ddp['nombreArchivoPlano'];
        $rutaArchivoErrores = Yii::getAlias('@webroot') . '/bodega/' . $ddp['rutaArchivoErrores'] . $ddp['nombreArchivoErrores'];

        if (!file_exists($rutaArchivo)) {
            $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'Validado con errores');
            $ddp->save();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['No se encontro el archivo']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $resultados = HelperExcelReaderDigitalizados::validateExcel($rutaArchivo, $rutaArchivoErrores);

        if (isset($resultados['errores']) && $resultados['errores']) {
            $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'validadoConErrores');
            $ddp->save();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => $resultados,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'validadoSinErrores');
        $ddp->save();

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => ['Se ha verificado el documento sin errores'],
            'data' => [],
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionProcessFile($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ], true);
        }

        $id = $request['idArchivoPlano'];
        $ddp = DocsDigitalizadosArchivoPlano::findOne($id);

        if (!$ddp) {
            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['Archivo plano no encontrado']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ], true);
        }

        $rutaArchivo = Yii::getAlias('@webroot') . '/bodega/' . $ddp['rutaArchivoPlano'] . $ddp['nombreArchivoPlano'];
        $logPath = Yii::getAlias('@webroot') . '/bodega/' . $ddp['rutaArchivoErrores'] . $ddp['nombreArchivoErrores'];

    
            // Si pasa validación, leer e insertar
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($rutaArchivo);
            $sheet = $spreadsheet->getActiveSheet();
            $datos = $sheet->toArray(null, true, true, true);
            $headers = [];
            foreach (range('A', $sheet->getHighestColumn()) as $col) {
                $headers[] = trim(strtolower($sheet->getCell($col . '1')->getValue()));
            }

            $transaction = Yii::$app->db->beginTransaction(Transaction::SERIALIZABLE);
            $registrosUnicos = [];
            $contadorFilasVacias = 0;
            try {
                for ($i = 2; $i <= count($datos); $i++) {
                    $fila = array_values($datos[$i]);

                    // Verificar si la fila está completamente vacía
                    $esFilaVacia = true;
                    foreach ($fila as $valor) {
                        if (trim($valor) !== '') {
                            $esFilaVacia = false;
                            break;
                        }
                    }

                    if ($esFilaVacia) {
                        $contadorFilasVacias++;
                        if ($contadorFilasVacias >= 2) {
                            break; // Detener si hay dos filas vacías seguidas
                        }
                        continue;
                    } else {
                        $contadorFilasVacias = 0;
                    }

                    // Verificar si la fila es duplicada (exactamente igual)
                    // Excluir columna 0 (número de orden)
                    $firmaFila = implode('|', array_map('trim', array_slice($fila, 1)));

                    if (in_array($firmaFila, $registrosUnicos)) {
                        continue; // Saltar fila duplicada (ignorando número de orden)
                    }
                    $registrosUnicos[] = $firmaFila;
                    $registrosUnicos[] = $firmaFila;

                    // Continuar con la inserción
                    $modelo = new DocumentosDigitalizados();
                    $modelo->idArchivoPlano =  $id;
                    $modelo->nombreCliente = trim($fila[1]);
                    $modelo->numeroDocumentoCliente = trim($fila[2]);
                    $modelo->fechaInicial = date('Y-m-d H:i:s', strtotime($fila[3]));
                    $modelo->notas = trim($fila[4]);
                    $modelo->serie = trim($fila[5]);
                    $modelo->subserie = trim($fila[6]);
                    $modelo->tipoDocumental = trim($fila[7]);
                    $modelo->nombreGdExpediente = trim($fila[8]);
                    $modelo->rutaArchivo = $this->limpiarNombreArchivo($fila[9]);
                    $modelo->nombreArchivo = $this->limpiarNombreArchivo($fila[10]);
                    $modelo->idUser = Yii::$app->user->identity->id;
                    $modelo->extensionArchivo = pathinfo($modelo->nombreArchivo, PATHINFO_EXTENSION);
                    $modelo->creacionDocumentoDigitalizado = date('Y-m-d H:i:s');

                    if (!$modelo->save()) {
                        $errores[] = "Error al guardar fila {$i}: " . json_encode($modelo->getErrors());
                    }
                }

                if (!empty($errores)) {
                    return HelperEncryptAes::encrypt([
                        'message' => 'Error al procesar el archivo.',
                        'data' => ['error' =>  $errores],
                        'status' => 322,
                    ], true);
                }

                $transaction->commit();

                $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'importadoSinErrores');
                $ddp->save();

                return HelperEncryptAes::encrypt([
                    'message' => 'Archivo procesado correctamente.',
                    'data' => ['status' => 'ok'],
                    'status' => 200,
                ], true);
            } catch (\Throwable $e) {
                $transaction->rollBack();

                file_put_contents($logPath, $e->getMessage());
                $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'ImportadoConErrores');
                $ddp->save();

                return HelperEncryptAes::encrypt([
                    'message' => 'Error al procesar el archivo.',
                    'data' => ['error' => $e->getMessage()],
                    'status' => 322,
                ], true);
            }
    }

    public function actionDownloadErrors($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $id = trim($request['idArchivoPlano']);
        $ddp = DocsDigitalizadosArchivoPlano::findOne($id);
        /* Enviar archivo en base 64 como respuesta de la petición **/
        $fileDownload = \api\components\HelperBodega::download($ddp->rutaArchivoErrores, $ddp->nombreArchivoErrores);

        if ($fileDownload) {
            //Lee el archivo dentro de una cadena en base 64
            $dataFile = base64_encode($fileDownload);
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => [],
                'data' => [], // data
                'fileName' => $ddp->nombreArchivoErrores, //filename
                'status' => 200,
            ];

            $return = HelperEncryptAes::encrypt($response, true);

            // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
            $return['datafile'] = $dataFile;

            return $return;
        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => Yii::t('app', 'dowloadDocuments')],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

        public function actionFinalizar($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $id = trim($request['idArchivoPlano']);
        $ddp = DocsDigitalizadosArchivoPlano::findOne($id);
        $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'finalizar');
        if(!$ddp->save()){
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => 'Error en la finalización de radicacion masiva',
                'data' => ['error' => $ddp->getErrors()],
                'status' => 322,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ha finalizado el proceso',
            'data' => ['message' => 'Finalización del proceso'],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    private function limpiarNombreArchivo($cadena) {
        $cadena = trim($cadena);
        // Reemplazar espacios por guion bajo
        $cadena = str_replace(' ', '_', $cadena);
        // Reemplazar caracteres especiales
        $cadena = strtr($cadena, [
            'á' => 'a', 'é' => 'e', 'í' => 'i',
            'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I',
            'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N',
        ]);
        // Remover otros caracteres no alfanuméricos opcionalmente
        $cadena = preg_replace('/[^A-Za-z0-9_\.\-\/]/', '', $cadena);
        return $cadena;
    }


    public function actionUpdate($request)
    {

        $decrypted = HelperEncryptAes::decryptGET($request, true);

        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            $request = '';
        }

        $fileUpload = UploadedFile::getInstanceByName('archivoPlano'); //Archivo recibido

        if(isset($fileUpload->error) && $fileUpload->error === 1){

            // return $fileUpload;

            $uploadMaxFilesize = ini_get('upload_max_filesize');

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'uploadMaxFilesize', [
                    'uploadMaxFilesize' => $uploadMaxFilesize
                ])]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        if ($fileUpload) {

            /**Valida el tamaño del archivo establecido en orfeo */
            $resultado = HelperFiles::validateCgTamanoArchivo($fileUpload);

            if (!$resultado['ok']) {
                $orfeoMaxFileSize = $resultado['data']['orfeoMaxFileSize'];

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'orfeoMaxFileSize', [
                        'orfeoMaxFileSize' => $orfeoMaxFileSize
                    ])]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $pathUploadFile = Yii::$app->params['digitizedFromFile']['foldersDigitizedFile'] . "/" . date('Y') . '/';
            $routeFileErrors = Yii::$app->params['digitizedFromFile']['foldersErrores'] . "/" . date('Y') . '/';



            $filename = Yii::$app->user->identity->id . '_' . time() . '_' . $fileUpload->name;
            $filenameErrors = Yii::$app->user->identity->id . '_' . time() . '_' . 'errores.txt';

            // Verificar que la carpeta exista y crearla en caso de que no exista
            if (!HelperBodega::createDirectory($pathUploadFile)['status']) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            if (!HelperBodega::createDirectory($routeFileErrors)['status']) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            if (!HelperBodega::saveUploadedFile($pathUploadFile, $filename, $fileUpload)) {

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
             // Leer archivo Excel
            try {
                $path =Yii::getAlias('@webroot/bodega/').$pathUploadFile.$filename;
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $hoja = $spreadsheet->getActiveSheet();
                $datos = $hoja->toArray();

                // Validar columnas
                $columnasEsperadas = [
                    "Número de orden", "Nombre cliente","Número identificación", "Fecha inicial", "Notas", "Serie", "Subserie",
                    "Tipo documental", "Nombre del expediente", "Ruta del archivo", "Nombre del archivo"
                ];

                $cabecera = array_map('trim', $datos[0]);
                if ($cabecera !== $columnasEsperadas) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' =>'El formato del archivo no es el correcto.',
                        'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                    
                }

            // Validar todas las filas y campos vacíos
                $errores = [];
                $contadorFilasVacias = 0;
                $cantidadRegistros = 0;
                for ($i = 1; $i < count($datos); $i++) {
                    $fila = array_values($datos[$i]);
                    // Verifica si toda la fila está vacía
                    $filaVacia = true;
                    foreach ($fila as $valor) {
                        if (trim($valor) !== '') {
                            $filaVacia = false;
                            break;
                        }
                    }

                    if ($filaVacia) {
                        $contadorFilasVacias++;
                        if ($contadorFilasVacias >= 2) {
                            // Se detectaron dos filas completamente vacías, se asume fin del archivo
                            break;
                        }
                        continue; // No procesa filas vacías
                    } else {
                        $contadorFilasVacias = 0; // Reinicia si encuentra una fila con datos
                    }
                    // Contamos la fila como válida
                    $cantidadRegistros++;
                    foreach ($datos[$i] as $j => $campo) {
                        if (trim($campo) === '') {
                            $errores[] = "<b>Fila " . ($i) . "</b>, campo <b>'" . $cabecera[$j] . "'</b> está vacío.<br>";
                        }
                    }
                }

                if (!empty($errores)) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => "El archivo tiene campos vacíos.",
                        'data' => ['error' => $errores],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $id = $request['idArchivoPlano'];

                $ddp = DocsDigitalizadosArchivoPlano::findOne(['idArchivoPlano' => $id]);


                $ddp->nombreArchivoPlano = $filename;
                $ddp->nombreArchivoErrores = $filenameErrors;
                $ddp->rutaArchivoPlano = $pathUploadFile;
                $ddp->rutaArchivoErrores = $routeFileErrors;
                $ddp->cantidadRegistros = $cantidadRegistros;
                $ddp->observacionArchivoPlano = $request['dataObservacion'] ?? 'Actualizado';
                $ddp->fechaCarga = date('Y-m-d H:i:s');
                $ddp->idUser = Yii::$app->user->identity->id;
                $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo', 'documentoActualizado');
                $ddp->save();

                $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'messageSaveDocDig');
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $message,
                    
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);

            } catch (\Exception $e) {
                Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => "Erro.",
                        'data' => ['error' => 'Error al procesar el archivo: ' . $e->getMessage()],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                
            }
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'errorValidacion'),
            'data' => print_r($fileUpload),
            'status' => Yii::$app->params['statusErrorValidacion'],
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
    

}
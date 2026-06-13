<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Monitoring extends \MX_Controller {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Monitoring_model');
        $this->load->library('jwt');
        $this->load->library('upload');
        $this->load->library('session');
    }

    /**
     * Parse multipart/form-data from php://input (for PUT/DELETE requests)
     */
    private function parse_multipart_form()
    {
        $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
        $input = [];
        
        // If it's multipart/form-data, parse manually
        if (strpos($content_type, 'multipart/form-data') !== false) {
            $boundary = '';
            if (preg_match('/boundary=([^;]+)/', $content_type, $matches)) {
                $boundary = trim($matches[1], '"');
            }
            
            if (!$boundary) {
                return [];
            }
            
            $raw = file_get_contents('php://input');
            $parts = preg_split('/' . preg_quote("--$boundary") . '/', $raw);
            
            foreach ($parts as $part) {
                if (empty(trim($part)) || $part === "--\r\n" || $part === "--") {
                    continue;
                }
                
                // Split headers from content
                $split = preg_split("/\r\n\r\n/", trim($part), 2);
                if (count($split) !== 2) {
                    continue;
                }
                
                $headers = $split[0];
                $content = rtrim($split[1], "\r\n");
                
                // Extract field name
                if (preg_match('/name="([^"]+)"/', $headers, $matches)) {
                    $name = $matches[1];
                    
                    // Check if it's a file upload
                    if (preg_match('/filename="([^"]+)"/', $headers, $filename_matches)) {
                        // Extract Content-Type for file
                        $file_content_type = 'application/octet-stream';
                        if (preg_match('/Content-Type:\s*([^\r\n]+)/', $headers, $type_matches)) {
                            $file_content_type = trim($type_matches[1]);
                        }
                        
                        $input[$name] = [
                            'name' => $filename_matches[1],
                            'type' => $file_content_type,
                            'content' => $content
                        ];
                    } else {
                        // Regular form field
                        $input[$name] = $content;
                    }
                }
            }
            
            return $input;
        }
        
        // Fallback for x-www-form-urlencoded
        if (strpos($content_type, 'application/x-www-form-urlencoded') !== false) {
            parse_str(file_get_contents('php://input'), $input);
            return $input ?? [];
        }
        
        // Return merged POST/FILES as last resort
        return array_merge($_POST ?? [], $_FILES ?? []);
    }

    /**
     * Generate full image URL
     */
    private function get_image_url($image_filename)
    {
        if (empty($image_filename)) {
            return null;
        }
        return 'http://localhost/smartflood_sensor/backend/uploads/images/' . $image_filename;
    }

    private function authenticate()
    {
        $token = $this->jwt->get_token_from_request();

        if (!$token) {
            return false;
        }

        return $this->jwt->verify($token);
    }

    private function get_status_banjir($tinggi_air)
    {
        $tinggi = (float) $tinggi_air;

        if ($tinggi >= 0 && $tinggi <= 50) {
            return 'Aman';
        }

        if ($tinggi <= 100) {
            return 'Waspada';
        }

        return 'Bahaya';
    }

    private function unauthorized($message = 'Unauthorized')
    {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => false,
            'message' => $message
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Route handler - dispatches to appropriate method based on HTTP verb
     */
    public function handle($id = null)
    {
        $method = $_SERVER['REQUEST_METHOD'];

        if ($method === 'GET') {
            if ($id) {
                $this->show($id);
            } else {
                $this->index();
            }
        } elseif ($method === 'POST') {
            $this->store();
        } elseif ($method === 'PUT') {
            $this->update($id);
        } elseif ($method === 'DELETE') {
            $this->delete($id);
        } else {
            http_response_code(405);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => false,
                'message' => 'Method not allowed'
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Get all monitoring data (no auth needed)
     * GET /api/monitoring
     */
    public function index()
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            $decoded = $this->authenticate();

            // Get pagination params
            $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
            $per_page = isset($_GET['per_page']) ? max(1, min(100, (int)$_GET['per_page'])) : 10;
            $offset = ($page - 1) * $per_page;

            if ($decoded) {
                $monitoring = $this->Monitoring_model->get_all_by_user($decoded->id, $per_page, $offset);
                $total = $this->Monitoring_model->count_by_user($decoded->id);
            } else {
                $monitoring = $this->Monitoring_model->get_all($per_page, $offset);
                $total = $this->Monitoring_model->count_all();
            }

            // Add full image URLs
            foreach ($monitoring as &$m) {
                if (!empty($m->foto_bukti)) {
                    $m->foto_bukti = $this->get_image_url($m->foto_bukti);
                } else {
                    $m->foto_bukti = null;
                }
            }

            http_response_code(200);
            echo json_encode([
                'status' => true,
                'message' => 'Monitoring retrieved successfully',
                'data' => $monitoring,
                'pagination' => [
                    'total' => (int)$total,
                    'per_page' => $per_page,
                    'current_page' => $page,
                    'last_page' => ceil($total / $per_page)
                ]
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    public function dashboard()
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            $decoded = $this->authenticate();

            if (!$decoded) {
                $this->unauthorized('Unauthorized: Invalid or missing token');
            }

            $latest = $this->Monitoring_model->get_latest_by_user($decoded->id, 5);

            foreach ($latest as &$m) {
                $m->foto_bukti = !empty($m->foto_bukti) ? $this->get_image_url($m->foto_bukti) : null;
            }

            http_response_code(200);
            echo json_encode([
                'status' => true,
                'message' => 'Dashboard retrieved successfully',
                'data' => [
                    'total' => (int) $this->Monitoring_model->count_by_user($decoded->id),
                    'aman' => (int) $this->Monitoring_model->count_by_user_and_status($decoded->id, 'Aman'),
                    'waspada' => (int) $this->Monitoring_model->count_by_user_and_status($decoded->id, 'Waspada'),
                    'bahaya' => (int) $this->Monitoring_model->count_by_user_and_status($decoded->id, 'Bahaya'),
                    'latest' => $latest
                ]
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Get single monitoring (no auth needed)
     * GET /api/monitoring/{id}
     */
    public function show($id)
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            // Validate ID
            if (!is_numeric($id)) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Invalid monitoring ID'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            $decoded = $this->authenticate();
            $monitoring = $decoded
                ? $this->Monitoring_model->get_by_id_and_user($id, $decoded->id)
                : $this->Monitoring_model->get_by_id($id);

            if (!$monitoring) {
                http_response_code(404);
                echo json_encode([
                    'status' => false,
                    'message' => 'Post not found'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Add full image URL
            if (!empty($monitoring->foto_bukti)) {
                $monitoring->foto_bukti = $this->get_image_url($monitoring->foto_bukti);
            } else {
                $monitoring->foto_bukti = null;
            }

            http_response_code(200);
            echo json_encode([
                'status' => true,
                'message' => 'Monitoring retrieved successfully',
                'data' => $monitoring
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Create new Monitoring (requires auth)
     * POST /api/monitoring
     */
    public function store()
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            $decoded = $this->authenticate();
            if (!$decoded) {
                $this->unauthorized('Unauthorized: Invalid or missing token');
            }

            // Get input data - handle both JSON and form-data
            $input = json_decode(file_get_contents('php://input'), true);
            
            // For POST with form-data, PHP auto-populates $_POST
            if (!$input && !empty($_POST)) {
                $input = $_POST;
            }

            // Validate input
            if (empty($input['lokasi_sungai']) || !isset($input['tinggi_air']) || empty($input['waktu_pengukuran']) || empty($input['deskripsi'])) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Lokasi Sungai, Waktu Pengukuran, Tinggi Air, and Deskripsi are required'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!is_numeric($input['tinggi_air']) || (float) $input['tinggi_air'] < 0) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Tinggi Air must be a positive number'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (empty($_FILES['foto_bukti']['name'])) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Foto Bukti is required'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }
        
            $monitoring_data = [
                'user_id' => $decoded->id,
                'lokasi_sungai' => htmlspecialchars($input['lokasi_sungai']),
                'waktu_pengukuran' => htmlspecialchars($input['waktu_pengukuran']),
                'tinggi_air' => htmlspecialchars($input['tinggi_air']),
                'status_banjir' => $this->get_status_banjir($input['tinggi_air']),
                'deskripsi' => htmlspecialchars($input['deskripsi'])
            ];

            // Handle file upload if present
            $image_name = '';
            if (!empty($_FILES['foto_bukti']['name'])) {
                $image_name = $this->_upload_image();
                if (!$image_name) {
                    http_response_code(400);
                    echo json_encode([
                        'status' => false,
                        'message' => 'Image upload failed'
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $monitoring_data['foto_bukti'] = $image_name;
            }

            // Create Monitoring
            $monitoring_id = $this->Monitoring_model->create($monitoring_data);

            if (!$monitoring_id) {
                http_response_code(500);
                echo json_encode([
                    'status' => false,
                    'message' => 'Failed to create monitoring'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Get created monitoring
            $monitoring = $this->Monitoring_model->get_by_id($monitoring_id);

            if (!empty($monitoring->foto_bukti)) {
                $monitoring->foto_bukti = $this->get_image_url($monitoring->foto_bukti);
            } else {
                $monitoring->foto_bukti = null;
            }

            http_response_code(201);
            echo json_encode([
                'status' => true,
                'message' => 'Monitoring created successfully',
                'data' => $monitoring
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Update monitoring (requires auth)
     * PUT /api/monitoring/{id}
     */
    public function update($id)
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            $decoded = $this->authenticate();
            if (!$decoded) {
                $this->unauthorized('Unauthorized: Invalid or missing token');
            }

            // Validate ID
            if (!is_numeric($id)) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Invalid monitoring ID'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            $old_monitoring = $this->Monitoring_model->get_by_id_and_user($id, $decoded->id);

            if (!$old_monitoring) {
                http_response_code(404);
                echo json_encode([
                    'status' => false,
                    'message' => 'Monitoring not found'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Get input data - handle both JSON and form-data
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) {
                $input = $this->parse_multipart_form();
                
                // If file exists in parsed data, repopulate $_FILES for upload library
                if (!empty($input['foto_bukti']) && is_array($input['foto_bukti']) && isset($input['foto_bukti']['content'])) {
                    $_FILES['foto_bukti'] = $input['foto_bukti'];
                }
            }

            // Validate input
            if (empty($input['lokasi_sungai']) || !isset($input['tinggi_air']) || empty($input['waktu_pengukuran']) || empty($input['deskripsi'])) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Lokasi Sungai, Waktu Pengukuran, Tinggi Air, and Deskripsi are required'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!is_numeric($input['tinggi_air']) || (float) $input['tinggi_air'] < 0) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Tinggi Air must be a positive number'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            $monitoring_data = [
                'lokasi_sungai' => htmlspecialchars($input['lokasi_sungai']),
                'waktu_pengukuran' => htmlspecialchars($input['waktu_pengukuran']),
                'tinggi_air' => htmlspecialchars($input['tinggi_air']),
                'status_banjir' => $this->get_status_banjir($input['tinggi_air']),
                'deskripsi' => htmlspecialchars($input['deskripsi'])
            ];

            // Handle file upload if present (optional for PUT)
            if (!empty($_FILES['foto_bukti']['name']) || (isset($input['foto_bukti']) && is_array($input['foto_bukti']) && !empty($input['foto_bukti']['name']))) {
                // Delete old image
                if (!empty($old_monitoring->foto_bukti)) {
                    $old_file = FCPATH . 'uploads/images/' . $old_monitoring->foto_bukti;
                    if (file_exists($old_file)) {
                        unlink($old_file);
                    }
                }

                $image_name = isset($_FILES['foto_bukti']['content'])
                    ? $this->_save_parsed_image($_FILES['foto_bukti'])
                    : $this->_upload_image();
                if ($image_name) {
                    $monitoring_data['foto_bukti'] = $image_name;
                }
                // If image upload fails, just skip it - don't fail the whole request for PUT
            }

            // Update monitoring
            $result = $this->Monitoring_model->update($id, $monitoring_data);

            if (!$result) {
                http_response_code(500);
                echo json_encode([
                    'status' => false,
                    'message' => 'Failed to update monitoring'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Get updated monitoring
            $monitoring = $this->Monitoring_model->get_by_id($id);

            if (!empty($monitoring->foto_bukti)) {
                $monitoring->foto_bukti = $this->get_image_url($monitoring->foto_bukti);
            } else {
                $monitoring->foto_bukti = null;
            }

            http_response_code(200);
            echo json_encode([
                'status' => true,
                'message' => 'Monitoring updated successfully',
                'data' => $monitoring
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Delete monitoring (requires auth)
     * DELETE /api/monitoring/{id}
     */
    public function delete($id)
    {
        header('Content-Type: application/json; charset=utf-8');
        ob_clean();

        try {
            $decoded = $this->authenticate();
            if (!$decoded) {
                $this->unauthorized('Unauthorized: Invalid or missing token');
            }

            // Validate ID
            if (!is_numeric($id)) {
                http_response_code(400);
                echo json_encode([
                    'status' => false,
                    'message' => 'Invalid monitoring ID'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Get Monitoring
            $monitoring = $this->Monitoring_model->get_by_id_and_user($id, $decoded->id);

            if (!$monitoring) {
                http_response_code(404);
                echo json_encode([
                    'status' => false,
                    'message' => 'Monitoring not found'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Delete image if exists
            if (!empty($monitoring->foto_bukti)) {
                $file = FCPATH . 'uploads/images/' . $monitoring->foto_bukti;
                if (file_exists($file)) {
                    unlink($file);
                }
            }

            // Delete monitoring
            $result = $this->Monitoring_model->delete($id);

            if (!$result) {
                http_response_code(500);
                echo json_encode([
                    'status' => false,
                    'message' => 'Failed to delete monitoring'
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }

            http_response_code(200);
            echo json_encode([
                'status' => true,
                'message' => 'Monitoring deleted successfully'
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;

        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'status' => false,
                'message' => 'Server error: ' . $e->getMessage()
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Upload image
     */
    private function _save_temp_file($content)
    {
        $temp_path = sys_get_temp_dir() . '/ci3_upload_' . uniqid() . '.tmp';
        file_put_contents($temp_path, $content);
        return $temp_path;
    }

    private function _upload_image()
    {
        $config['upload_path'] = FCPATH . 'uploads/images/';
        $config['allowed_types'] = 'jpg|jpeg|png';
        $config['max_size'] = 2048;
        $config['file_name'] = 'monitoring_' . time() . '_' . uniqid();

        if (!is_dir($config['upload_path'])) {
            mkdir($config['upload_path'], 0755, true);
        }

        $this->upload->initialize($config);

        if (!$this->upload->do_upload('foto_bukti')) {
            return false;
        }

        $upload_data = $this->upload->data();
        return $upload_data['file_name'];
    }

    private function _save_parsed_image($file)
    {
        if (empty($file['name']) || empty($file['content'])) {
            return false;
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png'];

        if (!in_array($extension, $allowed)) {
            return false;
        }

        $upload_path = FCPATH . 'uploads/images/';
        if (!is_dir($upload_path)) {
            mkdir($upload_path, 0755, true);
        }

        $file_name = 'monitoring_' . time() . '_' . uniqid() . '.' . $extension;
        $target = $upload_path . $file_name;

        return file_put_contents($target, $file['content']) !== false ? $file_name : false;
    }
}

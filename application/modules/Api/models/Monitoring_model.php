<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Monitoring_model extends \CI_Model {

    private $table = 'monitoring';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    /**
     * Get all posts with pagination
     */
    public function get_all($limit = 10, $offset = 0)
    {
        $query = $this->db
            ->select('id, user_id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->limit($limit, $offset)
            ->order_by('waktu_pengukuran', 'DESC')
            ->get($this->table);
        return $query->result();
    }

    public function get_all_by_user($user_id, $limit = 10, $offset = 0)
    {
        $query = $this->db
            ->select('id, user_id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->where('user_id', $user_id)
            ->limit($limit, $offset)
            ->order_by('waktu_pengukuran', 'DESC')
            ->get($this->table);
        return $query->result();
    }

    /**
     * Get total posts count
     */
    public function count_all()
    {
        return $this->db->count_all($this->table);
    }

    public function count_by_user($user_id)
    {
        return $this->db->where('user_id', $user_id)->count_all_results($this->table);
    }

    public function count_by_user_and_status($user_id, $status)
    {
        return $this->db
            ->where('user_id', $user_id)
            ->where('status_banjir', $status)
            ->count_all_results($this->table);
    }

    public function get_latest_by_user($user_id, $limit = 5)
    {
        $query = $this->db
            ->select('id, user_id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->where('user_id', $user_id)
            ->limit($limit)
            ->order_by('waktu_pengukuran', 'DESC')
            ->get($this->table);
        return $query->result();
    }

    /**
     * Get post by ID
     */
    public function get_by_id($id)
    {
        $query = $this->db
            ->select('id, user_id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->get_where($this->table, array('id' => $id));
        return $query->row();
    }

    public function get_by_id_and_user($id, $user_id)
    {
        $query = $this->db
            ->select('id, user_id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->get_where($this->table, array('id' => $id, 'user_id' => $user_id));
        return $query->row();
    }

    /**
     * Create new post
     */
    public function create($data)
    {
        $this->db->insert($this->table, $data);
        return $this->db->insert_id();
    }

    /**
     * Update post
     */
    public function update($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update($this->table, $data);
    }

    /**
     * Delete post
     */
    public function delete($id)
    {
        $this->db->where('id', $id);
        return $this->db->delete($this->table);
    }

    /**
     * Check if post exists
     */
    public function exists($id)
    {
        $query = $this->db->get_where($this->table, array('id' => $id));
        return $query->num_rows() > 0;
    }

    /**
     * Search posts
     */
    public function search($keyword, $limit = 10, $offset = 0)
    {
        $this->db->like('lokasi_sungai', $keyword);
        $this->db->or_like('description', $keyword);
        $this->db->limit($limit, $offset);
        $this->db->order_by('waktu_pengukuran', 'DESC');
        $query = $this->db->get($this->table);
        return $query->result();
    }

    /**
     * Get monitoring by user ID
     */
    public function get_by_user($user_id, $limit = 10, $offset = 0)
    {
        $query = $this->db
            ->select('id, lokasi_sungai, waktu_pengukuran, tinggi_air, status_banjir, deskripsi, foto_bukti')
            ->where('user_id', $user_id)
            ->limit($limit, $offset)
            ->order_by('created_at', 'DESC')
            ->get($this->table);
        return $query->result();
    }
}

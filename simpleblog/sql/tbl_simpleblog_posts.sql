<?php
// Table for holding the blog types (usually: site, context, personal)

//Table Name
$tablename = 'tbl_simpleblog_posts';

//Options line for comments, encoding and character set
$options = array(
   'type' => 'innodb',
   'comment' => 'This table holds content data for the simpleblog module', 
   'collate' => 'utf8_general_ci', 
   'character_set' => 'utf8'
);

// Fields
$fields = array(
    'author_kind'=>array('type'=>'text','length'=>16),
    'author_id'=>array('type'=>'text','length'=>32),
    'author_credit'=>array('type'=>'text','length'=>250),
    'source_key'=>array('type'=>'text','length'=>191),
    'source_url'=>array('type'=>'clob'),
    'source_hash'=>array('type'=>'text','length'=>64),
    'import_hash'=>array('type'=>'text','length'=>64),
    'featured_image'=>array('type'=>'clob'),
    'featured_alt'=>array('type'=>'clob'),
    'composition_json'=>array('type'=>'clob'),
    'legacy_content_html'=>array('type'=>'clob'),
    'published_at'=>array('type'=>'timestamp'),
    'required_tier_code'=>array('type'=>'text','length'=>32),
    'id' => array(
        'type' => 'text',
        'length' => 32
        ),
    'blogid' => array(
        'type' => 'text',
        'length' => 32
        ),
    'userid' => array(
        'type' => 'text',
        'length' => 25,
        'notnull' => TRUE,
        ),
    'datecreated' => array(
            'type' => 'timestamp',
            ),
    'modifierid' => array(
        'type' => 'text',
        'length' => 25,
        'notnull' => TRUE,
        ),
    'datemodified' => array(
            'type' => 'timestamp',
            ),
    'post_title' => array(
            'type' => 'clob',
            ),
    'post_content' => array(
            'type' => 'clob',
            ),
    'post_status' => array(
            'type' => 'text',
            'length' => 50,
            ),
    'post_type' => array(
            'type' => 'text',
            'length' => 50,
            ),
    'post_tags' => array(
            'type' => 'clob',
            ),
    );


// Indexes for the blog posts table
$name = 'tbl_simpleblog_posts_idx';

$indexes = array(
    'fields' => array(
        'userid' => array(),
        'blogid' => array(),
        'post_type' => array(),
        // Keep the composite lookup within InnoDB's key limit for long text.
        'post_content' => array('length' => 128),
        'post_title' => array('length' => 128),
        'post_tags' => array('length' => 128),
     )
);
$tableIndexes=['simpleblog_source_unique'=>['unique'=>true,'fields'=>['source_key'=>[]]]];
?>

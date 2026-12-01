<?php
use SockSpecsCN\MediaWebP as W;
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'sockspecs_cn' || wp_get_environment_type() !== 'local') throw new RuntimeException('Local domestic only');
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
function webp_ok($condition, $message) { if (!$condition) throw new RuntimeException($message); echo "PASS $message\n"; }
$staff = get_current_user_id(); $ids = []; $users = []; $products = [];
$dir = wp_get_upload_dir()['basedir'] . '/webp-fixture-' . bin2hex(random_bytes(6)); wp_mkdir_p($dir);
try {
 foreach (['jpg', 'png'] as $ext) {
  $file = "$dir/sample.$ext"; $im = imagecreatetruecolor(640,480);
  imagealphablending($im,false); imagesavealpha($im,true); imagefill($im,0,0,imagecolorallocatealpha($im,255,255,255,127));
  imagefilledrectangle($im,40,40,400,400,imagecolorallocatealpha($im,25,80,100,0));
  $ext==='jpg' ? imagejpeg($im,$file,90) : imagepng($im,$file); imagedestroy($im);
  $id=wp_insert_attachment(['post_title'=>'WebP fixture','post_mime_type'=>$ext==='jpg'?'image/jpeg':'image/png'],$file);$ids[]=$id;
  wp_update_attachment_metadata($id,wp_generate_attachment_metadata($id,$file));
  update_post_meta($id,'_wp_attachment_image_alt','Fixture alt');
  $before=W\snapshot($id);$hash=hash_file('sha256',$file);
  $product=wp_insert_post(['post_type'=>'product','post_status'=>'draft','post_title'=>'WebP reference fixture']);$products[]=$product;
  update_post_meta($product,'_thumbnail_id',$id); update_post_meta($product,'_product_image_gallery',(string)$id);
  $result=W\run($id,'convert');$converted=get_attached_file($id);
  webp_ok(get_post_mime_type($id)==='image/webp'&&wp_get_image_mime($converted)==='image/webp',"$ext converted, same attachment ID");
  webp_ok(hash_file('sha256',$file)===$hash,"$ext original file unchanged");
  webp_ok((int)get_post_thumbnail_id($product)===$id&&(string)get_post_meta($product,'_product_image_gallery',true)===(string)$id,'product references preserved');
  webp_ok(get_post_meta($id,'_wp_attachment_image_alt',true)==='Fixture alt','alt text preserved');
  $meta=wp_get_attachment_metadata($id);webp_ok($meta['width']===640&&$meta['height']===480&&!empty($meta['sizes']),'dimensions and thumbnails present');
  foreach($meta['sizes'] as $size)webp_ok(wp_get_image_mime(dirname($converted).'/'.$size['file'])==='image/webp','thumbnail is WebP');
  webp_ok(str_contains(wp_get_attachment_image($id,'medium'),'webp'),'rendered attachment HTML uses WebP');
  webp_ok($result['original_bytes']===filesize($file)&&$result['webp_bytes']===filesize($converted),'file sizes accurate');
  if($ext==='png'){$check=imagecreatefromwebp($converted);webp_ok((imagecolorat($check,0,0)>>24)>100,'PNG transparency retained');imagedestroy($check);}
  try{W\run($id,'convert');throw new Exception('Repeated conversion accepted');}catch(RuntimeException $e){webp_ok(str_contains($e->getMessage(),'转换记录'),'repeat conversion blocked');}
  // Simulate a subsequent native edit; our restore must still restore the pre-conversion snapshot.
  $edited=$meta;$edited['image_meta']['caption']='Edited after conversion';wp_update_attachment_metadata($id,$edited);
  W\run($id,'restore');webp_ok(W\snapshot($id)===$before,'restore returns original file, MIME and metadata');
  webp_ok(!get_post_meta($id,W\BACKUP,true)&&is_file($converted),'restore retains WebP files for any existing links');
 }
 $user=wp_insert_user(['user_login'=>'webp_fixture_'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'customer']);$users[]=$user;
 wp_set_current_user($user);try{W\run($ids[0],'convert');throw new Exception('Unauthorized conversion accepted');}catch(RuntimeException $e){webp_ok(str_contains($e->getMessage(),'权限'),'customer conversion denied');}
 wp_set_current_user($staff);
 try{W\local_file('/etc/hosts');throw new Exception('Outside file accepted');}catch(RuntimeException $e){webp_ok(true,'outside upload root rejected');}
 $id=$ids[0];W\run($id,'convert');$backup=get_post_meta($id,W\BACKUP,true);$original=wp_get_upload_dir()['basedir'].'/'.$backup['original']['file'];rename($original,$original.'.held');
 try{W\run($id,'restore');throw new Exception('Missing original accepted');}catch(RuntimeException $e){webp_ok(get_post_mime_type($id)==='image/webp'&&get_post_meta($id,W\BACKUP,true),'missing original fails without changing attachment');}
 rename($original.'.held',$original);W\run($id,'restore');
 // A thumbnail encoder failure must never switch the live attachment or remove source files.
 class WebPFixtureFailEditor extends WP_Image_Editor_GD {public function make_subsize($data){return new WP_Error('fixture','fixture');}}
 $fail=static fn()=>[WebPFixtureFailEditor::class];add_filter('wp_image_editors',$fail,999);
 $before=W\snapshot($id);$files=glob($dir.'/*');
 try{W\run($id,'convert');throw new Exception('Encoder failure accepted');}catch(RuntimeException $e){webp_ok(W\snapshot($id)===$before&&!get_post_meta($id,W\BACKUP,true)&&glob($dir.'/*')===$files,'thumbnail failure leaves original intact and removes partial output');}
 remove_filter('wp_image_editors',$fail,999);
 webp_ok(str_contains(W\controls($id),'转换为 WebP'),'media UI exposes conversion');
 echo "All WebP integration checks passed; fixtures removed below.\n";
} finally {
 wp_set_current_user($staff);
 foreach($products as $id)wp_delete_post($id,true);
 foreach($ids as $id)wp_delete_attachment($id,true);
 foreach($users as $id)wp_delete_user($id);
 foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);
}

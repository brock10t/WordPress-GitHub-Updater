<?php
/** Private classic theme and published post for native front-page health rendering. */
$theme_root=WP_CONTENT_DIR.'/themes/http-health-theme';mkdir($theme_root,0700,true);
file_put_contents($theme_root.'/style.css',"/*\nTheme Name: Private HTTP Health Theme\nVersion: 1.0\n*/\n");
file_put_contents($theme_root.'/header.php','<!doctype html><html><head><?php wp_head(); ?></head><body>HTTP-THEME-HEADER');
file_put_contents($theme_root.'/footer.php','HTTP-THEME-FOOTER<?php wp_footer(); ?></body></html>');
file_put_contents($theme_root.'/index.php', <<<'THEME'
<?php
$GLOBALS['single_theme_entered']=true;
get_header();
echo 'HTTP-THEME-START';
while(have_posts()){
 the_post();
 if(get_the_ID()===$GLOBALS['single_expected_post']){
  $GLOBALS['single_theme_post_rendered']=true;
  the_title('<h1>','</h1>');
  the_content();
 }
}
if(defined('TEN_T_SINGLE_HTTP_THEME_FATAL')&&TEN_T_SINGLE_HTTP_THEME_FATAL){throw new RuntimeException('Actual theme template fatal.');}
get_footer();
$GLOBALS['single_theme_finished']=true;
echo 'HTTP-THEME-END';
THEME
);
single_http_assert(register_theme_directory(WP_CONTENT_DIR.'/themes'),'Private theme root registration failed.');wp_clean_themes_cache();single_http_assert(!wp_get_theme('http-health-theme')->errors(),'Private theme invalid.');switch_theme('http-health-theme');
update_option('show_on_front','posts');$post=wp_insert_post(array('post_title'=>'HTTP front-page fixture','post_content'=>'HTTP-FRONT-PAGE-CONTENT','post_status'=>'publish','post_type'=>'post'),true);single_http_assert(!is_wp_error($post)&&$post>0,'Published theme fixture post failed.');$state['frontend_post']=$post;

<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * LLMs.txt Generator
 *
 * @package LLMsTxt
 * @author Bingyin
 * @version 0.0.1
 * @link https://llmstxt.org/
 */
class LLMsTxt_Plugin implements Typecho_Plugin_Interface
{
    /**
     * 激活插件方法,如果激活失败,直接抛出异常
     *
     * @access public
     * @return void
     * @throws Typecho_Plugin_Exception
     */
    public static function activate()
    {
        // 绑定钩子
        Typecho_Plugin::factory('Widget_Archive')->afterRender = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('admin/write-post.php')->finishPublish = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('admin/write-page.php')->finishPublish = array('LLMsTxt_Plugin', 'generateLLMsTxt');

        // 初始生成 llms.txt
        self::generateLLMsTxt();

        return '插件已激活，llms.txt 文件已生成';
    }

    /**
     * 禁用插件方法,如果禁用失败,直接抛出异常
     *
     * @access public
     * @return void
     * @throws Typecho_Plugin_Exception
     */
    public static function deactivate()
    {
        // 删除生成的 llms.txt 文件
        $llmsTxtPath = __TYPECHO_ROOT_DIR__ . '/llms.txt';
        if (file_exists($llmsTxtPath)) {
            @unlink($llmsTxtPath);
        }

        return '插件已禁用，llms.txt 文件已删除';
    }

    /**
     * 获取插件配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form 配置面板
     * @return void
     */
    public static function config(Typecho_Widget_Helper_Form $form)
    {
        $siteDescription = new Typecho_Widget_Helper_Form_Element_Textarea(
            'siteDescription',
            NULL,
            '',
            _t('网站描述'),
            _t('为 llms.txt 文件提供的网站描述，留空则使用系统设置中的描述')
        );
        $form->addInput($siteDescription);

        $postCount = new Typecho_Widget_Helper_Form_Element_Text(
            'postCount',
            NULL,
            '10',
            _t('文章数量'),
            _t('在 llms.txt 中包含的最新文章数量')
        );
        $form->addInput($postCount);

        $includePages = new Typecho_Widget_Helper_Form_Element_Radio(
            'includePages',
            array('1' => _t('是'), '0' => _t('否')),
            '1',
            _t('包含页面'),
            _t('是否在 llms.txt 中包含独立页面')
        );
        $form->addInput($includePages);

        $includeCategories = new Typecho_Widget_Helper_Form_Element_Radio(
            'includeCategories',
            array('1' => _t('是'), '0' => _t('否')),
            '1',
            _t('包含分类'),
            _t('是否在 llms.txt 中包含分类链接')
        );
        $form->addInput($includeCategories);

        $optionalContent = new Typecho_Widget_Helper_Form_Element_Textarea(
            'optionalContent',
            NULL,
            '',
            _t('可选内容'),
            _t('添加到 Optional 部分的自定义内容，每行一个链接，格式：[标题](链接): 描述')
        );
        $form->addInput($optionalContent);
    }

    /**
     * 个人用户的配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form
     * @return void
     */
    public static function personalConfig(Typecho_Widget_Helper_Form $form){}

    /**
     * 生成 llms.txt 文件
     *
     * @access public
     * @return void
     */
    public static function generateLLMsTxt()
    {
        try {
            $db = Typecho_Db::get();
            $options = Typecho_Widget::widget('Widget_Options');
            $pluginOptions = $options->plugin('LLMsTxt');

        // 获取网站基本信息
        $siteTitle = htmlspecialchars($options->title);
        $siteDescription = !empty($pluginOptions->siteDescription)
            ? htmlspecialchars($pluginOptions->siteDescription)
            : htmlspecialchars($options->description);

        // 开始构建 llms.txt 内容
        $content = "# {$siteTitle}\n\n";

        if (!empty($siteDescription)) {
            $content .= "> {$siteDescription}\n\n";
        }

        // 获取文章数量配置
        $postCount = !empty($pluginOptions->postCount) ? intval($pluginOptions->postCount) : 10;

        // 添加文章部分
        $content .= "## 文章\n\n";

        $posts = $db->fetchAll(
            $db->select()
                ->from('table.contents')
                ->where('table.contents.status = ?', 'publish')
                ->where('table.contents.type = ?', 'post')
                ->order('table.contents.created', Typecho_Db::SORT_DESC)
                ->limit($postCount)
        );

        if (!empty($posts)) {
            foreach ($posts as $post) {
                $permalink = Typecho_Router::url('post', array(
                    'cid' => $post['cid'],
                    'slug' => $post['slug']
                ), $options->index);

                $title = htmlspecialchars($post['title']);
                $excerpt = self::getPostExcerpt($post['text']);

                $content .= "- [{$title}]({$permalink}): {$excerpt}\n";
            }
        } else {
            $content .= "- 暂无文章\n";
        }

        // 添加页面部分（如果启用）
        if (!empty($pluginOptions->includePages) && $pluginOptions->includePages == '1') {
            $content .= "\n## 页面\n\n";

            $pages = $db->fetchAll(
                $db->select()
                    ->from('table.contents')
                    ->where('table.contents.status = ?', 'publish')
                    ->where('table.contents.type = ?', 'page')
                    ->order('table.contents.order', Typecho_Db::SORT_ASC)
            );

            foreach ($pages as $page) {
                $permalink = Typecho_Router::url('page', array(
                    'cid' => $page['cid'],
                    'slug' => $page['slug']
                ), $options->index);

                $title = htmlspecialchars($page['title']);
                $excerpt = self::getPostExcerpt($page['text']);

                $content .= "- [{$title}]({$permalink}): {$excerpt}\n";
            }
        }

        // 添加分类部分（如果启用）
        if (!empty($pluginOptions->includeCategories) && $pluginOptions->includeCategories == '1') {
            $content .= "\n## 分类\n\n";

            $categories = $db->fetchAll(
                $db->select()
                    ->from('table.metas')
                    ->where('table.metas.type = ?', 'category')
                    ->order('table.metas.order', Typecho_Db::SORT_ASC)
            );

            foreach ($categories as $category) {
                $permalink = Typecho_Router::url('category', array(
                    'slug' => $category['slug']
                ), $options->index);

                $name = htmlspecialchars($category['name']);
                $description = !empty($category['description'])
                    ? htmlspecialchars($category['description'])
                    : '分类页面';

                $content .= "- [{$name}]({$permalink}): {$description}\n";
            }
        }

        // 添加可选内容部分
        if (!empty($pluginOptions->optionalContent)) {
            $content .= "\n## Optional\n\n";
            $optionalLines = explode("\n", trim($pluginOptions->optionalContent));
            foreach ($optionalLines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $content .= "- {$line}\n";
                }
            }
        }

        // 写入文件
        $llmsTxtPath = __TYPECHO_ROOT_DIR__ . '/llms.txt';
        $result = file_put_contents($llmsTxtPath, $content, LOCK_EX);

        if ($result === false) {
            throw new Exception('无法写入 llms.txt 文件，请检查目录权限');
        }

        } catch (Exception $e) {
            // 记录错误日志
            error_log('LLMsTxt Plugin Error: ' . $e->getMessage());
        }
    }

    /**
     * 获取文章摘要
     *
     * @access private
     * @param string $text 文章内容
     * @return string
     */
    private static function getPostExcerpt($text)
    {
        // 移除摘要分隔符之后的内容
        $text = preg_replace('/<!--more-->.*$/s', '', $text);

        // 移除 Markdown 图片语法
        $text = preg_replace('/!\[.*?\]\(.*?\)/u', '', $text);

        // 移除 Markdown 链接语法，保留链接文本
        $text = preg_replace('/\[([^\]]+)\]\([^\)]+\)/u', '$1', $text);

        // 移除 Markdown 标题语法
        $text = preg_replace('/^#+\s*/mu', '', $text);

        // 移除 Markdown 强调语法
        $text = preg_replace('/[*_]{1,2}([^*_]+)[*_]{1,2}/u', '$1', $text);

        // 移除 Markdown 代码语法
        $text = preg_replace('/`([^`]+)`/u', '$1', $text);
        $text = preg_replace('/```[\s\S]*?```/u', '', $text);

        // 移除 Markdown 列表语法
        $text = preg_replace('/^[\s]*[-*+]\s+/mu', '', $text);
        $text = preg_replace('/^\d+\.\s+/mu', '', $text);

        // 移除 Markdown 引用语法
        $text = preg_replace('/^>\s*/mu', '', $text);

        // 移除 HTML 标签
        $text = strip_tags($text);

        // 清理多余的空白字符
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);

        // 截取前 120 个字符
        if (mb_strlen($text, 'UTF-8') > 120) {
            $text = mb_substr($text, 0, 120, 'UTF-8') . '...';
        }

        // 如果摘要为空，返回默认文本
        if (empty($text)) {
            $text = '这篇文章还没有摘要';
        }

        return $text;
    }
}
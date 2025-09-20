<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * LLMs.txt Generator
 *
 * @package LLMsTxt
 * @author Bingyin
 * @version 0.0.2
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
        // 绑定钩子（内容变更时再生成，避免前台每次渲染触发）
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishPublish = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishPublish = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        // 覆盖保存/删除/标记等变更
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishSave = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishDelete = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishMark = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishSave = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishDelete = array('LLMsTxt_Plugin', 'generateLLMsTxt');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishMark = array('LLMsTxt_Plugin', 'generateLLMsTxt');

        // 保险策略：已启用但文件缺失时，前台首次渲染时自动补齐（只判断是否存在，不做高频生成）
        Typecho_Plugin::factory('Widget_Archive')->afterRender = array('LLMsTxt_Plugin', 'ensureLLMsTxt');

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
            _t('在 llms.txt 中包含的最新文章数量（仅在“限制文章数量”开启时生效）')
        );
        $form->addInput($postCount);

        $limitPosts = new Typecho_Widget_Helper_Form_Element_Radio(
            'limitPosts',
            array('0' => _t('不限制'), '1' => _t('限制')),
            '0',
            _t('限制文章数量'),
            _t('默认不限制文章数量；开启后按上方数量取最新文章')
        );
        $form->addInput($limitPosts);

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

        $articlesTitle = new Typecho_Widget_Helper_Form_Element_Text(
            'articlesTitle',
            NULL,
            '',
            _t('文章标题'),
            _t('llms.txt 中文章部分的标题，留空则使用"文章"')
        );
        $form->addInput($articlesTitle);

        $pagesTitle = new Typecho_Widget_Helper_Form_Element_Text(
            'pagesTitle',
            NULL,
            '',
            _t('页面标题'),
            _t('llms.txt 中页面部分的标题，留空则使用"页面"')
        );
        $form->addInput($pagesTitle);

        $categoriesTitle = new Typecho_Widget_Helper_Form_Element_Text(
            'categoriesTitle',
            NULL,
            '',
            _t('分类标题'),
            _t('llms.txt 中分类部分的标题，留空则使用"分类"')
        );
        $form->addInput($categoriesTitle);

        $optionalTitle = new Typecho_Widget_Helper_Form_Element_Text(
            'optionalTitle',
            NULL,
            'Optional',
            _t('可选内容章节标题'),
            _t('llms.txt 中可选内容部分的标题')
        );
        $form->addInput($optionalTitle);

        $excerptLength = new Typecho_Widget_Helper_Form_Element_Text(
            'excerptLength',
            NULL,
            '100',
            _t('摘要字数'),
            _t('文章摘要的最大字符数，默认 100 字符')
        );
        $form->addInput($excerptLength);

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
    public static function generateLLMsTxt($arg1 = null, $arg2 = null, $arg3 = null)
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

        // 开始构建 llms.txt 内容（遵循 llmstxt 的 Markdown 结构）
        $content = "# {$siteTitle}\n\n";

        if (!empty($siteDescription)) {
            $content .= "> {$siteDescription}\n\n";
        }

        // 文章数量限制开关（默认不限制）
        $limitPosts = isset($pluginOptions->limitPosts) ? strval($pluginOptions->limitPosts) : '0';
        $postCount = !empty($pluginOptions->postCount) ? intval($pluginOptions->postCount) : 10;

        // 添加文章部分
        $articlesTitle = !empty($pluginOptions->articlesTitle)
            ? htmlspecialchars($pluginOptions->articlesTitle)
            : _t('文章');
        $content .= "## {$articlesTitle}\n\n";

        $select = $db->select()
            ->from('table.contents')
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.type = ?', 'post')
            ->order('table.contents.created', Typecho_Db::SORT_DESC);
        if ($limitPosts === '1') {
            $select->limit($postCount);
        }
        $posts = $db->fetchAll($select);

        if (!empty($posts)) {
            foreach ($posts as $post) {
                // 使用整行数据生成永久链接，适配多种固定链接结构
                $permalink = Typecho_Router::url('post', $post, $options->index);

                $title = htmlspecialchars($post['title']);
                $excerpt = self::getPostExcerpt($post['text']);

                $content .= "- [{$title}]({$permalink}): {$excerpt}\n";
            }
        } else {
            $content .= "- 暂无文章\n";
        }

        // 添加页面部分（如果启用）
        if (!empty($pluginOptions->includePages) && $pluginOptions->includePages == '1') {
            $pagesTitle = !empty($pluginOptions->pagesTitle)
                ? htmlspecialchars($pluginOptions->pagesTitle)
                : _t('页面');
            $content .= "\n## {$pagesTitle}\n\n";

            $pages = $db->fetchAll(
                $db->select()
                    ->from('table.contents')
                    ->where('table.contents.status = ?', 'publish')
                    ->where('table.contents.type = ?', 'page')
                    ->order('table.contents.order', Typecho_Db::SORT_ASC)
            );

            foreach ($pages as $page) {
                // 使用整行数据生成永久链接，适配多种固定链接结构
                $permalink = Typecho_Router::url('page', $page, $options->index);

                $title = htmlspecialchars($page['title']);
                $excerpt = self::getPostExcerpt($page['text']);

                $content .= "- [{$title}]({$permalink}): {$excerpt}\n";
            }
        }

        // 添加分类部分（如果启用）
        if (!empty($pluginOptions->includeCategories) && $pluginOptions->includeCategories == '1') {
            $categoriesTitle = !empty($pluginOptions->categoriesTitle)
                ? htmlspecialchars($pluginOptions->categoriesTitle)
                : _t('分类');
            $content .= "\n## {$categoriesTitle}\n\n";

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
            $optionalTitle = !empty($pluginOptions->optionalTitle)
                ? htmlspecialchars($pluginOptions->optionalTitle)
                : 'Optional';
            $content .= "\n## {$optionalTitle}\n\n";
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
     * 若 llms.txt 缺失则补生成（作为轻量级保险）
     *
     * @param mixed $widget 可选的 Archive 对象
     * @return void
     */
    public static function ensureLLMsTxt($widget = null)
    {
        $llmsTxtPath = __TYPECHO_ROOT_DIR__ . '/llms.txt';
        if (!file_exists($llmsTxtPath) || filesize($llmsTxtPath) === 0) {
            self::generateLLMsTxt();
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
        // 获取配置的摘要长度
        $options = Typecho_Widget::widget('Widget_Options');
        $pluginOptions = $options->plugin('LLMsTxt');
        $maxLength = !empty($pluginOptions->excerptLength) ? intval($pluginOptions->excerptLength) : 100;

        // 移除摘要分隔符之后的内容
        $text = preg_replace('/<!--more-->.*$/s', '', $text);

        // 移除代码块（需要在其他处理之前）
        $text = preg_replace('/```[\s\S]*?```/u', '', $text);
        $text = preg_replace('/~~~[\s\S]*?~~~/u', '', $text);
        $text = preg_replace('/^```.*$/mu', '', $text);

        // 移除 HTML 标签（在 Markdown 处理之前）
        $text = strip_tags($text);

        // 移除 Markdown 图片语法
        $text = preg_replace('/!\[.*?\]\(.*?\)/u', '', $text);

        // 移除 Markdown 链接语法，保留链接文本
        $text = preg_replace('/\[([^\]]+)\]\([^\)]+\)/u', '$1', $text);

        // 移除 Markdown 标题语法
        $text = preg_replace('/^\s*#{1,6}\s+/mu', '', $text);
        $text = preg_replace('/^\s*[-=]{3,}\s*$/mu', '', $text);
        $text = preg_replace('/#{1,6}\s*/u', '', $text);

        // 移除 Markdown 强调语法
        $text = preg_replace('/[*_]{2,}([^*_]+)[*_]{2,}/u', '$1', $text);
        $text = preg_replace('/[*_]([^*_]+)[*_]/u', '$1', $text);

        // 移除 Markdown 删除线语法
        $text = preg_replace('/~~([^~]+)~~/u', '$1', $text);

        // 移除 Markdown 代码语法
        $text = preg_replace('/`([^`]+)`/u', '$1', $text);

        // 移除 Markdown 列表语法，保留内容
        $text = preg_replace('/^[\s]*[-*+]\s+/mu', '', $text);
        $text = preg_replace('/^\s*\d+\.\s+/mu', '', $text);

        // 移除水平分隔线
        $text = preg_replace('/^\s{0,3}([-*_]\s*){3,}$/mu', '', $text);

        // 移除 Markdown 引用语法
        $text = preg_replace('/^\s*>\s*/mu', '', $text);

        // 移除表格语法
        $text = preg_replace('/^\s*\|.*\|\s*$/mu', '', $text);

        // 清理多余的空白字符和换行
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);

        // 如果文本为空，返回默认摘要
        if (empty($text)) {
            return '暂无摘要';
        }

        // 简单截取：直接按配置的字符数限制
        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength, 'UTF-8') . '...';
    }
}

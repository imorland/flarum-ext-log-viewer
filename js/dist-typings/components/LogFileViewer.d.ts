/// <reference types="mithril" />
import Component from 'flarum/common/Component';
export default class LogFileViewer extends Component {
    renderedFile: unknown;
    oninit(vnode: any): void;
    view(): JSX.Element;
    /**
     * The container is reused when another file opens, so without this it keeps the previous file's position.
     * Each load returns a new response object, so reopening a file also jumps to its newest lines.
     */
    scrollToNewest(el: Element, file: unknown): void;
}

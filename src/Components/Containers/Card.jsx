const Card = (props) => {
  return (
    <div
      className={`servv-card ${props.padding || "p-0"} ${
        props.align === "center" ? "mx-auto" : ""
      } ${props.background || "bg-white"} max-md:max-w-full w-full ${
        props.maxWidth ? `md:max-w-[${props.maxWidth}]` : ""
      }`}
    >
      {props.children}
    </div>
  );
};
export default Card;

# comment first

class Order:
    """Doc with def fake(): and # no comment
def not_code():
    """

    def total(
        self,
        items: list[int],
    ) -> dict[str, int]:
        if items:
            for item in items:
                yield item
# comment at column 0 does not close the block
        return {"a": 1,
  "b": 2}


def tabs():
	if True:
		return 1 + \
  2
